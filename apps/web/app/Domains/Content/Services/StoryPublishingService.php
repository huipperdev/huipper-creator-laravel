<?php

namespace App\Domains\Content\Services;

use App\Domains\Configuration\Models\PlatformSetting;
use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Models\Story;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PRD Section 11 (STORY-01..03):
 * 24-hour server-time expiring creator stories with unique view counting and 30-day private creator archive.
 */
final readonly class StoryPublishingService
{
    public function __construct(
        private ContentEntitlementService $entitlementService,
        private MediaPipelineService $mediaPipeline,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function publishStory(User $creator, array $input): Story
    {
        if (! $creator->isApprovedCreator() || $creator->isRestrictedFor('publishing')) {
            throw new AuthorizationException('Approved, unrestricted creator status is required to publish stories.');
        }

        $storiesSetting = PlatformSetting::query()->where('setting_key', 'stories.config')->first();
        $config = array_merge([
            'enabled' => true,
            'duration_hours' => 24,
            'max_active_per_creator' => 20,
            'creator_archive_enabled' => true,
            'creator_archive_days' => 30,
        ], (array) ($storiesSetting?->setting_value ?? []));

        if (! $config['enabled']) {
            throw ValidationException::withMessages(['story' => ['New story publishing is currently disabled by platform settings.']]);
        }

        $activeCount = Story::query()
            ->where('creator_user_id', $creator->id)
            ->where('state', 'published')
            ->where('expires_at_utc', '>', now()->utc())
            ->count();

        if ($activeCount >= (int) $config['max_active_per_creator']) {
            throw ValidationException::withMessages([
                'story' => ["Maximum active stories limit ({$config['max_active_per_creator']}) reached."],
            ]);
        }

        $accessMode = (string) ($input['access_mode'] ?? 'public_free');
        if (! in_array($accessMode, ['public_free', 'followers_free', 'subscribers'], true)) {
            throw ValidationException::withMessages(['access_mode' => ['Story access_mode must be public_free, followers_free, or subscribers.']]);
        }

        $asset = MediaAsset::query()->where('public_id', (string) $input['media_public_id'])->firstOrFail();
        if ($asset->owner_user_id !== $creator->id || ! in_array($asset->purpose, ['story_photo', 'story_video'], true)) {
            throw new AuthorizationException('Story media must be owned by this creator and uploaded for stories.');
        }
        if (! $asset->isPublishable()) {
            throw ValidationException::withMessages(['media_public_id' => ['Story media must finish processing before publication.']]);
        }

        $now = now()->utc();
        $expiresAt = $now->copy()->addHours((int) $config['duration_hours']);
        $archiveUntil = $config['creator_archive_enabled']
            ? $expiresAt->copy()->addDays((int) $config['creator_archive_days'])
            : null;

        $caption = isset($input['caption']) && trim((string) $input['caption']) !== ''
            ? mb_substr(strip_tags(trim((string) $input['caption'])), 0, 280)
            : null;

        return Story::query()->create([
            'creator_user_id' => $creator->id,
            'media_asset_id' => $asset->id,
            'caption' => $caption,
            'access_mode' => $accessMode,
            'state' => 'published',
            'published_at_utc' => $now,
            'expires_at_utc' => $expiresAt,
            'archive_until_utc' => $archiveUntil,
        ]);
    }

    public function recordUniqueView(Story $story, User $viewer): void
    {
        $decision = $this->entitlementService->evaluateStoryAccess($story, $viewer);
        if (! $decision['allowed'] || $viewer->id === $story->creator_user_id) {
            return;
        }

        DB::transaction(function () use ($story, $viewer): void {
            $inserted = DB::table('story_views')->insertOrIgnore([
                'story_id' => $story->id,
                'viewer_user_id' => $viewer->id,
                'viewed_at_utc' => now()->utc(),
            ]);

            if ($inserted > 0) {
                Story::query()->where('id', $story->id)->increment('views_count');
            }
        });
    }

    public function deleteStory(User $creator, Story $story): void
    {
        if ($story->creator_user_id !== $creator->id) {
            throw new AuthorizationException('You do not own this story.');
        }

        $story->update([
            'state' => 'deleted',
            'archive_until_utc' => $story->retained_for_moderation ? now()->utc()->addDays(30) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeForViewer(Story $story, ?User $viewer): array
    {
        $story->loadMissing(['creator.creatorProfile', 'mediaAsset']);
        $decision = $this->entitlementService->evaluateStoryAccess($story, $viewer);
        $unlocked = $decision['allowed'];

        $mediaPayload = null;
        if ($unlocked && $story->mediaAsset !== null && $story->mediaAsset->isPublishable()) {
            $signed = $this->mediaPipeline->issueSignedPlaybackUrl(
                $story->mediaAsset,
                $viewer,
                'story',
                $story->public_id
            );
            $mediaPayload = [
                'public_id' => $story->mediaAsset->public_id,
                'media_kind' => $story->mediaAsset->media_kind,
                'duration_seconds' => $story->mediaAsset->duration_seconds,
                'playback_url' => $signed['url'],
                'expires_at_utc' => $signed['expires_at_utc'],
            ];
        }

        return [
            'public_id' => $story->public_id,
            'access_mode' => $story->access_mode,
            'is_unlocked' => $unlocked,
            'lock_reason' => $unlocked ? null : $decision['reason'],
            'benefit_explanation' => (! $unlocked && $story->access_mode === 'subscribers')
                ? "Included with active subscription to @{$story->creator->username}."
                : ((! $unlocked && $story->access_mode === 'followers_free') ? "Follow @{$story->creator->username} for free to view." : null),
            'caption' => $unlocked ? $story->caption : null,
            'media' => $mediaPayload,
            'published_at_utc' => $story->published_at_utc?->toIso8601String(),
            'expires_at_utc' => $story->expires_at_utc?->toIso8601String(),
            // Aggregate reach is visible ONLY to the owning creator — never a public viewer list
            'views_count' => ($viewer !== null && $viewer->id === $story->creator_user_id) ? $story->views_count : null,
            'creator' => [
                'public_id' => $story->creator->public_id,
                'display_name' => $story->creator->display_name,
                'username' => $story->creator->username,
            ],
        ];
    }
}
