<?php

namespace App\Domains\Subscription\Services;

use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Subscription\Models\Entitlement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * PRD Sections 08, 09, 11, 12:
 * Single authoritative entitlement & block evaluator for posts, stories, and signed media URLs.
 */
final class ContentEntitlementService
{
    public function isBlockedBetween(?User $viewer, int $otherUserId): bool
    {
        if ($viewer === null || $viewer->id === $otherUserId) {
            return false;
        }

        return DB::table('user_blocks')
            ->where(function ($q) use ($viewer, $otherUserId) {
                $q->where('blocker_user_id', $viewer->id)
                    ->where('blocked_user_id', $otherUserId);
            })
            ->orWhere(function ($q) use ($viewer, $otherUserId) {
                $q->where('blocker_user_id', $otherUserId)
                    ->where('blocked_user_id', $viewer->id);
            })
            ->exists();
    }

    public function isFollowing(?User $viewer, int $creatorUserId): bool
    {
        if ($viewer === null) {
            return false;
        }

        return DB::table('follows')
            ->where('follower_user_id', $viewer->id)
            ->where('creator_user_id', $creatorUserId)
            ->exists();
    }

    public function hasActiveSubscription(?User $viewer, int $creatorUserId): bool
    {
        if ($viewer === null || ! $viewer->isOperational()) {
            return false;
        }

        $now = now()->utc();

        return Entitlement::query()
            ->where('user_id', $viewer->id)
            ->where('creator_user_id', $creatorUserId)
            ->where('grant_type', 'subscription')
            ->whereIn('status', ['active', 'grace'])
            ->where('starts_at_utc', '<=', $now)
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at_utc')->orWhere('expires_at_utc', '>', $now);
            })
            ->exists();
    }

    public function hasPpvPostGrant(?User $viewer, Post $post): bool
    {
        if ($viewer === null || ! $viewer->isOperational()) {
            return false;
        }

        return Entitlement::query()
            ->where('user_id', $viewer->id)
            ->where('grant_type', 'ppv_post')
            ->where('scope_type', 'post')
            ->where('scope_id', $post->id)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * @return array{allowed: bool, reason: string}
     */
    public function evaluatePostAccess(Post $post, ?User $viewer, bool $previewAsFan = false): array
    {
        $creator = $post->relationLoaded('creator')
            ? $post->creator
            : User::query()->find($post->creator_user_id);

        if ($creator === null || ! $creator->isOperational()) {
            return ['allowed' => false, 'reason' => 'CREATOR_UNAVAILABLE'];
        }

        if ($viewer !== null && ! $viewer->isOperational()) {
            return ['allowed' => false, 'reason' => 'ACCOUNT_RESTRICTED'];
        }

        if ($this->isBlockedBetween($viewer, $creator->id)) {
            return ['allowed' => false, 'reason' => 'BLOCKED'];
        }

        // Creator viewing own post (unless preview-as-fan mode is requested)
        if ($viewer !== null && $viewer->id === $creator->id && ! $previewAsFan) {
            if (in_array($post->state, ['removed', 'quarantined'], true)) {
                return ['allowed' => false, 'reason' => 'MODERATION_REMOVED'];
            }

            return ['allowed' => true, 'reason' => 'OWNER'];
        }

        if (in_array($post->state, ['quarantined', 'removed'], true)) {
            return ['allowed' => false, 'reason' => 'MODERATION_REMOVED'];
        }

        // Archived posts remain accessible to existing PPV buyers / active subscribers if already published,
        // while stopping new discovery/sales (PRD Section 09 Deletion and takedown).
        if ($post->state === 'archived') {
            if ($post->access_mode === 'ppv' && $this->hasPpvPostGrant($viewer, $post)) {
                return ['allowed' => true, 'reason' => 'PPV_ENTITLED_ARCHIVED'];
            }

            return ['allowed' => false, 'reason' => 'POST_ARCHIVED'];
        }

        if ($post->state !== 'published') {
            return ['allowed' => false, 'reason' => 'NOT_PUBLISHED'];
        }

        return match ($post->access_mode) {
            'public_free' => ['allowed' => true, 'reason' => 'PUBLIC_FREE'],
            'followers_free' => ($viewer !== null && ($this->isFollowing($viewer, $creator->id) || $this->hasActiveSubscription($viewer, $creator->id)))
                ? ['allowed' => true, 'reason' => 'FOLLOWER_ENTITLED']
                : ['allowed' => false, 'reason' => 'FOLLOWER_REQUIRED'],
            'subscribers' => $this->hasActiveSubscription($viewer, $creator->id)
                ? ['allowed' => true, 'reason' => 'SUBSCRIBER_ENTITLED']
                : ['allowed' => false, 'reason' => 'SUBSCRIPTION_REQUIRED'],
            'ppv' => $this->hasPpvPostGrant($viewer, $post)
                ? ['allowed' => true, 'reason' => 'PPV_ENTITLED']
                : ['allowed' => false, 'reason' => 'PPV_PURCHASE_REQUIRED'],
            default => ['allowed' => false, 'reason' => 'UNKNOWN_ACCESS_MODE'],
        };
    }

    /**
     * @return array{allowed: bool, reason: string}
     */
    public function evaluateStoryAccess(Story $story, ?User $viewer): array
    {
        $creator = $story->relationLoaded('creator')
            ? $story->creator
            : User::query()->find($story->creator_user_id);

        if ($creator === null || ! $creator->isOperational()) {
            return ['allowed' => false, 'reason' => 'CREATOR_UNAVAILABLE'];
        }

        if ($viewer !== null && ! $viewer->isOperational()) {
            return ['allowed' => false, 'reason' => 'ACCOUNT_RESTRICTED'];
        }

        if ($this->isBlockedBetween($viewer, $creator->id)) {
            return ['allowed' => false, 'reason' => 'BLOCKED'];
        }

        if (in_array($story->state, ['quarantined', 'removed', 'deleted'], true)) {
            return ['allowed' => false, 'reason' => 'STORY_REMOVED'];
        }

        // PRD Section 11: Access is based on server time, including on stale clients
        if (! $story->isActiveNow()) {
            return ['allowed' => false, 'reason' => 'STORY_EXPIRED'];
        }

        if ($viewer !== null && $viewer->id === $creator->id) {
            return ['allowed' => true, 'reason' => 'OWNER'];
        }

        return match ($story->access_mode) {
            'public_free' => ['allowed' => true, 'reason' => 'PUBLIC_FREE'],
            'followers_free' => ($viewer !== null && ($this->isFollowing($viewer, $creator->id) || $this->hasActiveSubscription($viewer, $creator->id)))
                ? ['allowed' => true, 'reason' => 'FOLLOWER_ENTITLED']
                : ['allowed' => false, 'reason' => 'FOLLOWER_REQUIRED'],
            'subscribers' => $this->hasActiveSubscription($viewer, $creator->id)
                ? ['allowed' => true, 'reason' => 'SUBSCRIBER_ENTITLED']
                : ['allowed' => false, 'reason' => 'SUBSCRIPTION_REQUIRED'],
            default => ['allowed' => false, 'reason' => 'UNKNOWN_ACCESS_MODE'],
        };
    }
}
