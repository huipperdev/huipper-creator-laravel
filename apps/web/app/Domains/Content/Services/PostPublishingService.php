<?php

namespace App\Domains\Content\Services;

use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Models\Post;
use App\Domains\Creator\Models\Category;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use App\Support\Outbox\OutboxRecorder;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class PostPublishingService
{
    public function __construct(
        private ContentEntitlementService $entitlementService,
        private MediaPipelineService $mediaPipeline,
        private AuditLogger $auditLogger,
        private OutboxRecorder $outboxRecorder,
    ) {}

    /**
     * PRD POST-01..03: Creates or updates a creator post with strict media ownership, readiness, and buyer-protection rules.
     *
     * @param  array<string, mixed>  $input
     */
    public function savePost(User $creator, array $input, ?Post $existing = null): Post
    {
        if (! $creator->isApprovedCreator() || $creator->isRestrictedFor('publishing')) {
            throw new AuthorizationException('Approved, unrestricted creator status is required to publish posts.');
        }

        if ($existing !== null && $existing->creator_user_id !== $creator->id) {
            throw new AuthorizationException('You do not own this post.');
        }

        // PRD Section 29: Require accepted community rules before publishing
        $targetAction = (string) ($input['publish_action'] ?? 'draft'); // draft | schedule | publish
        if (in_array($targetAction, ['schedule', 'publish'], true)) {
            $acceptedRules = $creator->consents()
                ->where('consent_type', 'community_rules')
                ->where('accepted', true)
                ->exists();
            if (! $acceptedRules) {
                throw ValidationException::withMessages([
                    'community_rules' => ['You must accept the Community Guidelines before publishing content.'],
                ]);
            }
        }

        $accessMode = (string) ($input['access_mode'] ?? 'public_free');
        if (! in_array($accessMode, ['public_free', 'followers_free', 'subscribers', 'ppv'], true)) {
            throw ValidationException::withMessages(['access_mode' => ['Invalid access mode.']]);
        }

        $ppvPriceMinor = null;
        $ppvCurrency = strtoupper((string) ($input['ppv_currency'] ?? config('app.currency', 'USD')));
        if ($accessMode === 'ppv') {
            $ppvPriceMinor = (int) ($input['ppv_price_minor'] ?? 0);
            if ($ppvPriceMinor < 100 || $ppvPriceMinor > 100_000) {
                throw ValidationException::withMessages([
                    'ppv_price_minor' => ['Pay-per-view price must be between $1.00 (100 minor units) and $1,000.00.'],
                ]);
            }
        }

        // Resolve and validate attached media assets
        $mediaPublicIds = array_values(array_unique((array) ($input['media_public_ids'] ?? [])));
        $resolvedMedia = [];
        if ($mediaPublicIds !== []) {
            if (count($mediaPublicIds) > 10) {
                throw ValidationException::withMessages(['media_public_ids' => ['A post may attach up to 10 media items.']]);
            }

            $assets = MediaAsset::query()->whereIn('public_id', $mediaPublicIds)->get()->keyBy('public_id');
            $videoCount = 0;
            $imageCount = 0;

            foreach ($mediaPublicIds as $publicId) {
                /** @var MediaAsset|null $asset */
                $asset = $assets->get((string) $publicId);
                if ($asset === null || $asset->owner_user_id !== $creator->id) {
                    throw new AuthorizationException('Cannot attach media owned by another account.');
                }
                if (! in_array($asset->purpose, ['post_image', 'post_video'], true)) {
                    throw ValidationException::withMessages([
                        'media_public_ids' => ["Media [{$publicId}] was not uploaded for post publishing."],
                    ]);
                }
                if ($asset->media_kind === 'video') {
                    $videoCount++;
                } else {
                    $imageCount++;
                }

                if (in_array($targetAction, ['schedule', 'publish'], true) && ! $asset->isPublishable()) {
                    throw ValidationException::withMessages([
                        'media_public_ids' => ["Media [{$publicId}] is not yet processed and approved (state={$asset->processing_state}/{$asset->moderation_state})."],
                    ]);
                }

                $resolvedMedia[] = $asset;
            }

            // PRD POST-02: Up to 10 images OR 1 video per post
            if ($videoCount > 1 || ($videoCount === 1 && $imageCount > 0)) {
                throw ValidationException::withMessages([
                    'media_public_ids' => ['A post may contain up to 10 images or a single video.'],
                ]);
            }
        }

        $caption = isset($input['caption']) ? trim((string) $input['caption']) : '';
        if (mb_strlen($caption) > 5000) {
            throw ValidationException::withMessages(['caption' => ['Caption cannot exceed 5,000 characters.']]);
        }

        if (in_array($targetAction, ['schedule', 'publish'], true) && $caption === '' && $resolvedMedia === []) {
            throw ValidationException::withMessages(['caption' => ['Published post requires a caption or at least one processed media item.']]);
        }

        // PRD Section 09: Protect already-sold posts from value removal without versioned replacement/refund workflow
        if ($existing !== null && $existing->has_purchases) {
            $existingMediaIds = $existing->mediaAssets()->pluck('media_assets.id')->sort()->values()->all();
            $newMediaIds = collect($resolvedMedia)->pluck('id')->sort()->values()->all();
            if ($existingMediaIds !== $newMediaIds) {
                throw ValidationException::withMessages([
                    'media_public_ids' => ['Cannot remove or swap media on an already-purchased post without a buyer-impact refund workflow.'],
                ]);
            }
        }

        $scheduledForUtc = null;
        $publishedAtUtc = $existing?->published_at_utc;
        $nextState = 'draft';

        if ($targetAction === 'schedule') {
            if (empty($input['scheduled_for_utc'])) {
                throw ValidationException::withMessages(['scheduled_for_utc' => ['Scheduled UTC timestamp is required.']]);
            }
            $scheduledForUtc = Carbon::parse((string) $input['scheduled_for_utc'])->utc();
            if ($scheduledForUtc->lte(now()->utc())) {
                throw ValidationException::withMessages(['scheduled_for_utc' => ['Scheduled time must be in the future (UTC).']]);
            }
            $nextState = 'scheduled';
        } elseif ($targetAction === 'publish') {
            $nextState = 'published';
            $publishedAtUtc ??= now()->utc();
        }

        $categoryId = $existing?->category_id;
        if (! empty($input['category_public_id'])) {
            $categoryId = Category::query()
                ->where('public_id', (string) $input['category_public_id'])
                ->where('is_active', true)
                ->value('id');
        }

        $tags = collect((array) ($input['tags'] ?? []))
            ->map(fn ($t) => strtolower(preg_replace('/[^A-Za-z0-9_]/', '', (string) $t) ?? ''))
            ->filter(fn ($t) => $t !== '')
            ->unique()
            ->take(10)
            ->values()
            ->all();

        $teaserText = isset($input['teaser_text']) && trim((string) $input['teaser_text']) !== ''
            ? mb_substr(strip_tags(trim((string) $input['teaser_text'])), 0, 220)
            : ($accessMode === 'public_free' ? mb_substr($caption, 0, 220) : 'Exclusive creator release');

        return DB::transaction(function () use (
            $creator,
            $existing,
            $categoryId,
            $caption,
            $teaserText,
            $tags,
            $accessMode,
            $ppvPriceMinor,
            $ppvCurrency,
            $input,
            $nextState,
            $scheduledForUtc,
            $publishedAtUtc,
            $resolvedMedia
        ): Post {
            $wasPublished = $existing?->state === 'published';
            $nextVersion = $existing !== null ? ($existing->current_version + 1) : 1;

            if ($existing === null) {
                $post = Post::query()->create([
                    'creator_user_id' => $creator->id,
                    'category_id' => $categoryId,
                    'caption' => $caption,
                    'teaser_text' => $teaserText,
                    'tags' => $tags,
                    'access_mode' => $accessMode,
                    'ppv_price_minor' => $ppvPriceMinor,
                    'ppv_currency' => $ppvCurrency,
                    'comments_enabled' => isset($input['comments_enabled']) ? (bool) $input['comments_enabled'] : true,
                    'state' => $nextState,
                    'current_version' => 1,
                    'scheduled_for_utc' => $scheduledForUtc,
                    'published_at_utc' => $publishedAtUtc,
                ]);
            } else {
                $existing->update([
                    'category_id' => $categoryId,
                    'caption' => $caption,
                    'teaser_text' => $teaserText,
                    'tags' => $tags,
                    'access_mode' => $accessMode,
                    'ppv_price_minor' => $ppvPriceMinor,
                    'ppv_currency' => $ppvCurrency,
                    'comments_enabled' => isset($input['comments_enabled']) ? (bool) $input['comments_enabled'] : $existing->comments_enabled,
                    'state' => $nextState,
                    'current_version' => $nextVersion,
                    'scheduled_for_utc' => $scheduledForUtc,
                    'published_at_utc' => $publishedAtUtc,
                ]);
                $post = $existing;
            }

            // Sync ordered post media attachments
            DB::table('post_media')->where('post_id', $post->id)->delete();
            foreach ($resolvedMedia as $idx => $asset) {
                DB::table('post_media')->insert([
                    'post_id' => $post->id,
                    'media_asset_id' => $asset->id,
                    'position' => $idx,
                    'is_thumbnail' => $idx === 0,
                ]);
            }

            DB::table('post_versions')->insert([
                'post_id' => $post->id,
                'version' => $post->current_version,
                'caption' => $caption,
                'access_mode' => $accessMode,
                'ppv_price_minor' => $ppvPriceMinor,
                'media_asset_ids' => json_encode(collect($resolvedMedia)->pluck('public_id')->all()),
                'edited_by_user_id' => $creator->id,
                'created_at' => now()->utc(),
            ]);

            if (! $wasPublished && $nextState === 'published') {
                CreatorProfile::query()->where('user_id', $creator->id)->increment('posts_count');
                $this->outboxRecorder->record(
                    eventType: 'PostPublished',
                    aggregateType: 'post',
                    aggregatePublicId: $post->public_id,
                    payload: [
                        'post_public_id' => $post->public_id,
                        'creator_public_id' => $creator->public_id,
                        'access_mode' => $post->access_mode,
                    ],
                    actorPublicId: $creator->public_id,
                );
            }

            return $post->fresh(['creator.creatorProfile', 'mediaAssets', 'category']) ?? $post;
        });
    }

    /**
     * PRD Section 09 Acceptance: Scheduled content publishes once in UTC regardless of creator timezone.
     */
    public function publishDueScheduledPosts(): int
    {
        $publishedCount = 0;

        DB::transaction(function () use (&$publishedCount): void {
            $duePosts = Post::query()
                ->where('state', 'scheduled')
                ->where('scheduled_for_utc', '<=', now()->utc())
                ->lockForUpdate()
                ->get();

            foreach ($duePosts as $post) {
                $creator = User::query()->find($post->creator_user_id);
                if ($creator === null || ! $creator->isApprovedCreator() || $creator->isRestrictedFor('publishing')) {
                    continue;
                }

                // Re-verify all referenced media remain publishable
                $allReady = $post->mediaAssets->every(fn (MediaAsset $m) => $m->isPublishable());
                if (! $allReady) {
                    continue;
                }

                $post->update([
                    'state' => 'published',
                    'published_at_utc' => now()->utc(),
                ]);

                CreatorProfile::query()->where('user_id', $creator->id)->increment('posts_count');

                $this->outboxRecorder->record(
                    eventType: 'PostPublished',
                    aggregateType: 'post',
                    aggregatePublicId: $post->public_id,
                    payload: [
                        'post_public_id' => $post->public_id,
                        'creator_public_id' => $creator->public_id,
                        'access_mode' => $post->access_mode,
                        'scheduled' => true,
                    ],
                    actorPublicId: $creator->public_id,
                );

                $publishedCount++;
            }
        });

        return $publishedCount;
    }

    public function archiveOrDeleteRequest(User $creator, Post $post, string $action, ?string $reason = null): Post
    {
        if ($post->creator_user_id !== $creator->id) {
            throw new AuthorizationException('You do not own this post.');
        }

        if ($action === 'archive') {
            $post->update([
                'state' => 'archived',
                'archived_at_utc' => now()->utc(),
            ]);

            return $post;
        }

        // PRD Section 09 Deletion and takedown: deleting already-sold media enters buyer-impact review
        if ($post->has_purchases) {
            $post->update([
                'state' => 'delete_requested',
                'moderation_note' => $reason ?? 'Creator requested deletion of purchased post',
            ]);
            $this->auditLogger->record(
                actor: $creator,
                action: 'post.delete_requested_with_buyers',
                targetType: 'post',
                targetPublicId: $post->public_id,
                reason: $reason ?? 'Buyer-impact review required',
            );

            return $post;
        }

        $post->update(['state' => 'removed', 'archived_at_utc' => now()->utc()]);

        return $post;
    }

    /**
     * PRD Section 08 & 09: Safe serialization — NEVER exposes protected caption or media URLs before entitlement!
     *
     * @param  array{liked?: bool, bookmarked?: bool}  $viewerInteractions
     * @return array<string, mixed>
     */
    public function serializeForViewer(
        Post $post,
        ?User $viewer,
        bool $previewAsFan = false,
        array $viewerInteractions = [],
    ): array {
        $post->loadMissing(['creator.creatorProfile', 'mediaAssets', 'category']);
        $access = $this->entitlementService->evaluatePostAccess($post, $viewer, $previewAsFan);
        $unlocked = $access['allowed'];

        $mediaSummary = [
            'total_count' => $post->mediaAssets->count(),
            'image_count' => $post->mediaAssets->where('media_kind', 'image')->count(),
            'video_count' => $post->mediaAssets->where('media_kind', 'video')->count(),
        ];

        $unlockedMedia = [];
        if ($unlocked) {
            foreach ($post->mediaAssets as $asset) {
                if ($asset->isPublishable()) {
                    $signed = $this->mediaPipeline->issueSignedPlaybackUrl($asset, $viewer, 'post', $post->public_id);
                    $unlockedMedia[] = [
                        'public_id' => $asset->public_id,
                        'media_kind' => $asset->media_kind,
                        'mime' => $asset->detected_mime,
                        'width' => $asset->width,
                        'height' => $asset->height,
                        'duration_seconds' => $asset->duration_seconds,
                        'alt_text' => $asset->alt_text,
                        'playback_url' => $signed['url'],
                        'expires_at_utc' => $signed['expires_at_utc'],
                    ];
                }
            }
        }

        $priceObj = ($post->access_mode === 'ppv' && $post->ppv_price_minor !== null)
            ? (new Money($post->ppv_price_minor, $post->ppv_currency))->toArray()
            : null;

        $cp = $post->creator->creatorProfile;
        $creatorAvatarUrl = $this->mediaPipeline->signedProfileAssetUrl($cp?->avatarMedia, $viewer, $post->creator->public_id);
        $creatorCoverUrl = $this->mediaPipeline->signedProfileAssetUrl($cp?->coverMedia, $viewer, $post->creator->public_id);

        $ppvExternalProductId = null;
        if ($post->access_mode === 'ppv') {
            $mappedProduct = \App\Domains\Commerce\Models\ProviderProductMapping::query()
                ->where('product_type', 'ppv_post')
                ->where('product_ref_id', $post->id)
                ->where('readiness_state', 'ready')
                ->value('external_product_id');
            $ppvExternalProductId = is_string($mappedProduct) && $mappedProduct !== ''
                ? $mappedProduct
                : 'ppv_'.$post->public_id;
        }

        $pluginRegistry = app(\App\Domains\Operations\Services\PluginRuntimeRegistry::class);
        $watermarkEnabled = $unlocked
            && in_array($post->access_mode, ['subscribers', 'ppv'], true)
            && $viewer !== null
            && $pluginRegistry->isEnabled('watermark-guard', false);

        return [
            'public_id' => $post->public_id,
            'version' => $post->current_version,
            'state' => $post->state,
            'access_mode' => $post->access_mode,
            'is_unlocked' => $unlocked,
            'lock_reason' => $unlocked ? null : $access['reason'],
            'ppv_price' => $priceObj,
            'ppv_external_product_id' => $ppvExternalProductId,
            'watermark' => $watermarkEnabled ? [
                'enabled' => true,
                'label' => '@'.$viewer->username,
                'opacity' => (float) $pluginRegistry->getSetting('watermark-guard', 'opacity', 0.18),
                'position' => (string) $pluginRegistry->getSetting('watermark-guard', 'position', 'bottom_right'),
            ] : null,
            'teaser_text' => $post->teaser_text,
            // Protected caption is strictly null when locked!
            'caption' => $unlocked ? $post->caption : null,
            'tags' => $post->tags ?? [],
            'category' => $post->category ? [
                'public_id' => $post->category->public_id,
                'name' => $post->category->name,
                'slug' => $post->category->slug,
            ] : null,
            'creator' => [
                'public_id' => $post->creator->public_id,
                'display_name' => $post->creator->display_name,
                'username' => $post->creator->username,
                'avatar_url' => $creatorAvatarUrl,
                'cover_url' => $creatorCoverUrl,
                'is_verified_badge' => (bool) ($cp?->is_verified_badge ?? false),
            ],
            'media_summary' => $mediaSummary,
            'media' => $unlockedMedia,
            'comments_enabled' => $post->comments_enabled,
            'counts' => [
                'likes' => $post->likes_count,
                'comments' => $post->comments_count,
                'bookmarks' => $post->bookmarks_count,
            ],
            'viewer_state' => [
                'liked' => $viewerInteractions['liked'] ?? false,
                'bookmarked' => $viewerInteractions['bookmarked'] ?? false,
            ],
            'published_at_utc' => $post->published_at_utc?->toIso8601String(),
            'scheduled_for_utc' => ($viewer !== null && $viewer->id === $post->creator_user_id)
                ? $post->scheduled_for_utc?->toIso8601String()
                : null,
        ];
    }
}
