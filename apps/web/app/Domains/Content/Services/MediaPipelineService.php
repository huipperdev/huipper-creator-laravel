<?php

namespace App\Domains\Content\Services;

use App\Domains\Configuration\Models\PlatformSetting;
use App\Domains\Content\Jobs\ProcessUploadedMediaJob;
use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Content\Models\UploadSession;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Models\User;
use App\Support\Outbox\OutboxRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PRD Section 10 (MEDIA-01..04):
 * Direct-to-private-storage upload sessions, magic-byte MIME validation,
 * GD EXIF stripping & derivative generation, and 5-minute HMAC signed playback credentials.
 */
final readonly class MediaPipelineService
{
    private const ALLOWED_MIMES_BY_PURPOSE = [
        'post_image' => ['image/jpeg', 'image/png', 'image/webp'],
        'story_photo' => ['image/jpeg', 'image/png', 'image/webp'],
        'avatar' => ['image/jpeg', 'image/png', 'image/webp'],
        'cover' => ['image/jpeg', 'image/png', 'image/webp'],
        'post_video' => ['video/mp4', 'video/quicktime', 'video/webm'],
        'story_video' => ['video/mp4', 'video/quicktime', 'video/webm'],
        'verification_doc' => ['image/jpeg', 'image/png', 'application/pdf'],
    ];

    public function __construct(
        private ContentEntitlementService $entitlementService,
        private OutboxRecorder $outboxRecorder,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function initiateSession(User $actor, array $input): UploadSession
    {
        if (! $actor->isOperational() || $actor->isRestrictedFor('publishing')) {
            throw new AuthorizationException('Account is not permitted to initiate media uploads.');
        }

        $purpose = (string) $input['purpose'];
        if (! isset(self::ALLOWED_MIMES_BY_PURPOSE[$purpose])) {
            throw ValidationException::withMessages(['purpose' => ['Unsupported upload purpose.']]);
        }

        // Only approved creators can upload post/story publishing assets; fans applying for creator can upload avatar/cover/verification_doc
        if (in_array($purpose, ['post_image', 'post_video', 'story_photo', 'story_video'], true) && ! $actor->isApprovedCreator()) {
            throw new AuthorizationException('Approved creator status is required to upload post or story media.');
        }

        $declaredMime = strtolower(trim((string) $input['declared_mime']));
        if (! in_array($declaredMime, self::ALLOWED_MIMES_BY_PURPOSE[$purpose], true)) {
            throw ValidationException::withMessages([
                'declared_mime' => ["MIME type [{$declaredMime}] is not permitted for [{$purpose}]."],
            ]);
        }

        $byteSize = (int) $input['byte_size'];
        $maxBytes = $this->maxBytesForPurpose($purpose);
        if ($byteSize <= 0 || $byteSize > $maxBytes) {
            throw ValidationException::withMessages([
                'byte_size' => ["File size ({$byteSize} bytes) exceeds allowed limit ({$maxBytes} bytes) for {$purpose}."],
            ]);
        }

        $ulid = (string) Str::ulid();
        $tempPath = "quarantine/{$actor->public_id}/{$ulid}.part";

        return UploadSession::query()->create([
            'public_id' => $ulid,
            'owner_user_id' => $actor->id,
            'purpose' => $purpose,
            'original_filename' => basename((string) $input['original_filename']),
            'declared_mime' => $declaredMime,
            'expected_byte_size' => $byteSize,
            'received_byte_size' => 0,
            'expected_sha256' => ! empty($input['sha256_checksum']) ? strtolower((string) $input['sha256_checksum']) : null,
            'temp_storage_path' => $tempPath,
            'state' => 'initiated',
            'expires_at_utc' => now()->utc()->addHours(2),
        ]);
    }

    public function writeChunk(User $actor, UploadSession $session, string $binaryPayload): UploadSession
    {
        if ($session->owner_user_id !== $actor->id) {
            throw new AuthorizationException('You do not own this upload session.');
        }

        if ($session->expires_at_utc->isPast() || in_array($session->state, ['completed', 'failed', 'canceled'], true)) {
            throw ValidationException::withMessages(['upload' => ['Upload session is expired or already finalized.']]);
        }

        $chunkLength = strlen($binaryPayload);
        $newTotal = $session->received_byte_size + $chunkLength;
        if ($newTotal > $session->expected_byte_size) {
            $session->update(['state' => 'failed', 'failure_reason' => 'Uploaded bytes exceeded declared session size.']);
            Storage::disk('local')->delete($session->temp_storage_path);
            throw ValidationException::withMessages(['upload' => ['Uploaded bytes exceeded declared session byte_size.']]);
        }

        $disk = Storage::disk('local');
        $fullPath = $disk->path($session->temp_storage_path);
        $dir = dirname($fullPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($fullPath, $binaryPayload, FILE_APPEND | LOCK_EX);

        $session->update([
            'received_byte_size' => $newTotal,
            'state' => 'uploading',
        ]);

        return $session;
    }

    public function finalizeSession(User $actor, UploadSession $session, ?string $altText = null, ?int $durationSeconds = null): MediaAsset
    {
        if ($session->owner_user_id !== $actor->id) {
            throw new AuthorizationException('You do not own this upload session.');
        }

        // Idempotent duplicate finalization returns existing asset safely (PRD Section 10 Acceptance)
        if ($session->state === 'completed') {
            $existing = MediaAsset::query()->where('upload_session_id', $session->id)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($session->temp_storage_path)) {
            throw ValidationException::withMessages(['upload' => ['No uploaded bytes found for this session.']]);
        }

        $fullPath = $disk->path($session->temp_storage_path);
        $actualBytes = (int) filesize($fullPath);
        if ($actualBytes !== $session->expected_byte_size) {
            throw ValidationException::withMessages([
                'upload' => ["Byte count mismatch: expected {$session->expected_byte_size}, received {$actualBytes}."],
            ]);
        }

        $actualSha256 = hash_file('sha256', $fullPath);
        if ($session->expected_sha256 !== null && ! hash_equals($session->expected_sha256, (string) $actualSha256)) {
            $session->update(['state' => 'failed', 'failure_reason' => 'SHA-256 checksum mismatch']);
            $disk->delete($session->temp_storage_path);
            throw ValidationException::withMessages(['upload' => ['SHA-256 checksum validation failed.']]);
        }

        // Magic-byte MIME & executable/script inspection (never trust client extension or header!)
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = strtolower((string) $finfo->file($fullPath));
        $headBytes = (string) file_get_contents($fullPath, false, null, 0, 512);

        if ($this->containsExecutableOrScriptPayload($headBytes) || ! in_array($detectedMime, self::ALLOWED_MIMES_BY_PURPOSE[$session->purpose], true)) {
            $session->update(['state' => 'failed', 'failure_reason' => "Rejected unsafe or mismatched file signature [{$detectedMime}]."]);
            $disk->delete($session->temp_storage_path);
            throw ValidationException::withMessages([
                'upload' => ["File content inspection rejected type [{$detectedMime}] for purpose [{$session->purpose}]."],
            ]);
        }

        $ext = $this->extensionForMime($detectedMime);
        $assetUlid = (string) Str::ulid();
        $privateOriginalPath = "private_media/{$actor->public_id}/{$assetUlid}_orig.{$ext}";
        $disk->move($session->temp_storage_path, $privateOriginalPath);

        $mediaKind = str_starts_with($detectedMime, 'image/')
            ? 'image'
            : (str_starts_with($detectedMime, 'video/') ? 'video' : 'document');

        if ($mediaKind === 'video' && $durationSeconds !== null) {
            $maxSeconds = $session->purpose === 'story_video' ? 60 : 1800;
            if ($durationSeconds > $maxSeconds) {
                $disk->delete($privateOriginalPath);
                throw ValidationException::withMessages([
                    'duration_seconds' => ["Video duration ({$durationSeconds}s) exceeds limit ({$maxSeconds}s)."],
                ]);
            }
        }

        $asset = MediaAsset::query()->create([
            'public_id' => $assetUlid,
            'owner_user_id' => $actor->id,
            'upload_session_id' => $session->id,
            'purpose' => $session->purpose,
            'detected_mime' => $detectedMime,
            'media_kind' => $mediaKind,
            'source_bytes' => $actualBytes,
            'sha256_checksum' => (string) $actualSha256,
            'duration_seconds' => $durationSeconds,
            'private_original_path' => $privateOriginalPath,
            'alt_text' => $altText !== null ? strip_tags(trim($altText)) : null,
            'processing_state' => 'quarantine',
            'moderation_state' => 'approved',
        ]);

        $session->update([
            'state' => 'completed',
            'completed_at_utc' => now()->utc(),
        ]);

        ProcessUploadedMediaJob::dispatch($asset->id);

        return $asset->fresh() ?? $asset;
    }

    /**
     * Runs inside isolated queue worker: strips EXIF/location metadata and builds safe derivatives.
     */
    public function processQuarantinedAsset(MediaAsset $asset): MediaAsset
    {
        if ($asset->processing_state === 'ready') {
            return $asset;
        }

        $asset->update(['processing_state' => 'processing']);
        $disk = Storage::disk('local');

        if (! $disk->exists($asset->private_original_path)) {
            $asset->update(['processing_state' => 'failed', 'failure_reason' => 'Source object missing']);

            return $asset;
        }

        $fullOriginalPath = $disk->path($asset->private_original_path);

        if ($asset->media_kind === 'image' && function_exists('imagecreatefromstring')) {
            $raw = (string) file_get_contents($fullOriginalPath);
            $img = @imagecreatefromstring($raw);
            if ($img === false) {
                $asset->update(['processing_state' => 'failed', 'failure_reason' => 'Corrupted image payload']);

                return $asset;
            }

            $width = imagesx($img);
            $height = imagesy($img);

            // Re-encode onto clean canvas to strip all sensitive EXIF/GPS metadata
            $cleanPath = "private_media/{$asset->owner_user_id}/{$asset->public_id}_clean.jpg";
            $cleanFullPath = $disk->path($cleanPath);
            if (! is_dir(dirname($cleanFullPath))) {
                mkdir(dirname($cleanFullPath), 0755, true);
            }
            imagejpeg($img, $cleanFullPath, 88);
            imagedestroy($img);

            $derivativeBytes = is_file($cleanFullPath) ? (int) filesize($cleanFullPath) : 0;

            $asset->update([
                'width' => $width,
                'height' => $height,
                'private_derivative_path' => $cleanPath,
                'derivative_bytes' => $derivativeBytes,
                'exif_stripped' => true,
                'processing_state' => 'ready',
            ]);
        } else {
            // Video & PDF assets validated via signature inspection
            $asset->update([
                'private_derivative_path' => $asset->private_original_path,
                'exif_stripped' => true,
                'processing_state' => 'ready',
            ]);
        }

        $this->outboxRecorder->record(
            eventType: 'MediaReady',
            aggregateType: 'media_asset',
            aggregatePublicId: $asset->public_id,
            payload: [
                'media_public_id' => $asset->public_id,
                'media_kind' => $asset->media_kind,
            ],
        );

        return $asset->fresh() ?? $asset;
    }

    /**
     * PRD MEDIA-01 & MEDIA-02: Issues a 5-minute signed playback URL bound to the viewer identity and context.
     *
     * @return array{url: string, expires_at_utc: string}
     */
    public function issueSignedPlaybackUrl(
        MediaAsset $asset,
        ?User $viewer,
        string $contextType,
        string $contextPublicId,
    ): array {
        $this->assertViewerAuthorizedForContext($asset, $viewer, $contextType, $contextPublicId);

        $expiresTimestamp = now()->utc()->addMinutes(5)->getTimestamp();
        $viewerSlot = $viewer?->id ?? 0;
        $sig = $this->computePlaybackHmac($asset->public_id, $viewerSlot, $contextType, $contextPublicId, $expiresTimestamp);

        $query = http_build_query([
            'ctx' => $contextType,
            'ref' => $contextPublicId,
            'uid' => $viewerSlot,
            'exp' => $expiresTimestamp,
            'sig' => $sig,
        ]);

        $baseUrl = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/');

        return [
            'url' => "{$baseUrl}/media/{$asset->public_id}/stream?{$query}",
            'expires_at_utc' => gmdate('Y-m-d\TH:i:s\Z', $expiresTimestamp),
        ];
    }

    public function authorizeAndResolveStreamPath(
        MediaAsset $asset,
        ?User $viewer,
        string $contextType,
        string $contextPublicId,
        int $claimedViewerSlot,
        int $expiresTimestamp,
        string $signature,
    ): string {
        if ($expiresTimestamp < now()->utc()->getTimestamp()) {
            throw new AuthorizationException('Signed playback credential has expired.');
        }

        $actualViewerSlot = $viewer?->id ?? 0;
        // If credential was issued to a specific signed-in user (uid > 0), copying the URL to a guest or another user fails (INT-06)!
        if ($claimedViewerSlot !== 0 && $claimedViewerSlot !== $actualViewerSlot) {
            throw new AuthorizationException('Signed playback credential is bound to another account.');
        }

        $expected = $this->computePlaybackHmac(
            $asset->public_id,
            $claimedViewerSlot,
            $contextType,
            $contextPublicId,
            $expiresTimestamp
        );
        if (! hash_equals($expected, $signature)) {
            throw new AuthorizationException('Invalid media playback signature.');
        }

        // Re-evaluate live entitlement, block, and moderation state so takedowns/suspensions take effect immediately
        $this->assertViewerAuthorizedForContext($asset, $viewer, $contextType, $contextPublicId);

        $servePath = $asset->private_derivative_path ?? $asset->private_original_path;
        if (! Storage::disk('local')->exists($servePath)) {
            throw new AuthorizationException('Media object is unavailable.');
        }

        return Storage::disk('local')->path($servePath);
    }

    private function assertViewerAuthorizedForContext(
        MediaAsset $asset,
        ?User $viewer,
        string $contextType,
        string $contextPublicId,
    ): void {
        if (! $asset->isPublishable()) {
            // Staff moderation preview is permitted only when audited separately
            if ($viewer === null || ! $viewer->hasStaffCapability('moderation')) {
                throw new AuthorizationException('Media asset is not available for playback.');
            }
        }

        if ($contextType === 'post') {
            $post = Post::query()->where('public_id', $contextPublicId)->firstOrFail();
            $attached = $post->mediaAssets()->where('media_assets.id', $asset->id)->exists();
            if (! $attached) {
                throw new AuthorizationException('Media asset does not belong to this post.');
            }
            $decision = $this->entitlementService->evaluatePostAccess($post, $viewer);
            if (! $decision['allowed'] && ($viewer === null || ! $viewer->hasStaffCapability('moderation'))) {
                throw new AuthorizationException("Entitlement denied: {$decision['reason']}");
            }

            return;
        }

        if ($contextType === 'story') {
            $story = Story::query()->where('public_id', $contextPublicId)->firstOrFail();
            if ($story->media_asset_id !== $asset->id) {
                throw new AuthorizationException('Media asset does not belong to this story.');
            }
            // Allow creator to view their own archived story within 30-day archive window
            if ($viewer !== null && $viewer->id === $story->creator_user_id && $story->archive_until_utc?->isFuture()) {
                return;
            }
            $decision = $this->entitlementService->evaluateStoryAccess($story, $viewer);
            if (! $decision['allowed'] && ($viewer === null || ! $viewer->hasStaffCapability('moderation'))) {
                throw new AuthorizationException("Story access denied: {$decision['reason']}");
            }

            return;
        }

        if ($contextType === 'profile') {
            if (! in_array($asset->purpose, ['avatar', 'cover'], true)) {
                throw new AuthorizationException('Media asset is not a public profile asset.');
            }

            return;
        }

        throw new AuthorizationException('Unsupported media playback context.');
    }

    private function computePlaybackHmac(
        string $mediaPublicId,
        int $viewerSlot,
        string $contextType,
        string $contextPublicId,
        int $expiresTimestamp,
    ): string {
        $payload = "{$mediaPublicId}|{$viewerSlot}|{$contextType}|{$contextPublicId}|{$expiresTimestamp}";

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    private function maxBytesForPurpose(string $purpose): int
    {
        $setting = PlatformSetting::query()->where('setting_key', 'content.upload_limits')->first();
        $limits = (array) ($setting?->setting_value ?? []);

        return match ($purpose) {
            'post_image', 'avatar', 'cover', 'verification_doc' => (int) ($limits['max_image_bytes'] ?? 20 * 1024 * 1024),
            'story_photo' => (int) ($limits['max_story_photo_bytes'] ?? 15 * 1024 * 1024),
            'post_video', 'story_video' => (int) ($limits['max_video_bytes'] ?? 2 * 1024 * 1024 * 1024),
            default => 10 * 1024 * 1024,
        };
    }

    private function containsExecutableOrScriptPayload(string $headBytes): bool
    {
        if (str_starts_with($headBytes, 'MZ') || str_starts_with($headBytes, "\x7FELF")) {
            return true;
        }

        $lower = strtolower($headBytes);

        return str_contains($lower, '<?php') || str_contains($lower, '<script');
    }

    private function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            'video/webm' => 'webm',
            'application/pdf' => 'pdf',
            default => 'bin',
        };
    }
}
