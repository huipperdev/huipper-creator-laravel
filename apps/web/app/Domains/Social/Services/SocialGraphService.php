<?php

namespace App\Domains\Social\Services;

use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Content\Services\PostPublishingService;
use App\Domains\Content\Services\StoryPublishingService;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Social\Models\Comment;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Models\User;
use App\Support\Outbox\OutboxRecorder;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PRD Section 08 (SOC-01..03):
 * Follows, likes, bookmarks, 1-level comments, block/mute visibility, cursor-paginated Following feed, and Discover search.
 */
final readonly class SocialGraphService
{
    public function __construct(
        private ContentEntitlementService $entitlementService,
        private PostPublishingService $postPublishingService,
        private StoryPublishingService $storyPublishingService,
        private OutboxRecorder $outboxRecorder,
    ) {}

    public function follow(User $fan, User $creator): void
    {
        if (! $fan->isOperational() || ! $creator->isApprovedCreator()) {
            throw new AuthorizationException('Target account cannot be followed.');
        }

        if ($fan->id === $creator->id) {
            throw ValidationException::withMessages(['creator' => ['You cannot follow your own profile.']]);
        }

        if ($this->entitlementService->isBlockedBetween($fan, $creator->id)) {
            throw new AuthorizationException('Action unavailable between these accounts.');
        }

        DB::transaction(function () use ($fan, $creator): void {
            $inserted = DB::table('follows')->insertOrIgnore([
                'follower_user_id' => $fan->id,
                'creator_user_id' => $creator->id,
                'created_at' => now()->utc(),
            ]);

            if ($inserted > 0) {
                CreatorProfile::query()->where('user_id', $creator->id)->increment('followers_count');
            }
        });
    }

    /**
     * PRD Section 08: An unfollow action never cancels a paid subscription.
     */
    public function unfollow(User $fan, User $creator): void
    {
        DB::transaction(function () use ($fan, $creator): void {
            $deleted = DB::table('follows')
                ->where('follower_user_id', $fan->id)
                ->where('creator_user_id', $creator->id)
                ->delete();

            if ($deleted > 0) {
                CreatorProfile::query()
                    ->where('user_id', $creator->id)
                    ->where('followers_count', '>', 0)
                    ->decrement('followers_count');
            }
        });
    }

    public function setPostLike(User $actor, Post $post, bool $like): void
    {
        if (! $actor->isOperational() || $this->entitlementService->isBlockedBetween($actor, $post->creator_user_id)) {
            throw new AuthorizationException('Unable to react to this post.');
        }
        if ($post->state !== 'published') {
            throw new AuthorizationException('Post is unavailable.');
        }

        DB::transaction(function () use ($actor, $post, $like): void {
            if ($like) {
                $inserted = DB::table('post_likes')->insertOrIgnore([
                    'user_id' => $actor->id,
                    'post_id' => $post->id,
                    'created_at' => now()->utc(),
                ]);
                if ($inserted > 0) {
                    Post::query()->where('id', $post->id)->increment('likes_count');
                }
            } else {
                $deleted = DB::table('post_likes')
                    ->where('user_id', $actor->id)
                    ->where('post_id', $post->id)
                    ->delete();
                if ($deleted > 0) {
                    Post::query()->where('id', $post->id)->where('likes_count', '>', 0)->decrement('likes_count');
                }
            }
        });
    }

    /**
     * PRD Section 08: Bookmarking a locked post saves the teaser to library and NEVER grants entitlement.
     */
    public function setPostBookmark(User $actor, Post $post, bool $bookmark): void
    {
        if (! $actor->isOperational() || $this->entitlementService->isBlockedBetween($actor, $post->creator_user_id)) {
            throw new AuthorizationException('Unable to bookmark this post.');
        }
        if ($post->state !== 'published') {
            throw new AuthorizationException('Post is unavailable.');
        }

        DB::transaction(function () use ($actor, $post, $bookmark): void {
            if ($bookmark) {
                $inserted = DB::table('post_bookmarks')->insertOrIgnore([
                    'user_id' => $actor->id,
                    'post_id' => $post->id,
                    'created_at' => now()->utc(),
                ]);
                if ($inserted > 0) {
                    Post::query()->where('id', $post->id)->increment('bookmarks_count');
                }
            } else {
                $deleted = DB::table('post_bookmarks')
                    ->where('user_id', $actor->id)
                    ->where('post_id', $post->id)
                    ->delete();
                if ($deleted > 0) {
                    Post::query()->where('id', $post->id)->where('bookmarks_count', '>', 0)->decrement('bookmarks_count');
                }
            }
        });
    }

    public function addComment(User $actor, Post $post, string $body, ?string $parentPublicId = null): Comment
    {
        if (! $post->comments_enabled) {
            throw ValidationException::withMessages(['body' => ['Comments are disabled on this post.']]);
        }

        $access = $this->entitlementService->evaluatePostAccess($post, $actor);
        if (! $access['allowed']) {
            throw new AuthorizationException('You must have access to this post before commenting.');
        }

        $cleanBody = trim(strip_tags($body));
        if ($cleanBody === '' || mb_strlen($cleanBody) > 1000) {
            throw ValidationException::withMessages(['body' => ['Comment must be between 1 and 1,000 characters.']]);
        }

        $parentId = null;
        if ($parentPublicId !== null && $parentPublicId !== '') {
            $parent = Comment::query()
                ->where('public_id', $parentPublicId)
                ->where('post_id', $post->id)
                ->firstOrFail();

            // PRD Section 08: Launch comments have strictly ONE reply level
            if ($parent->parent_comment_id !== null) {
                throw ValidationException::withMessages([
                    'parent_public_id' => ['Replies are limited to one nested level.'],
                ]);
            }
            $parentId = $parent->id;
        }

        return DB::transaction(function () use ($actor, $post, $parentId, $cleanBody): Comment {
            $comment = Comment::query()->create([
                'post_id' => $post->id,
                'author_user_id' => $actor->id,
                'parent_comment_id' => $parentId,
                'body' => $cleanBody,
                'state' => 'visible',
            ]);

            Post::query()->where('id', $post->id)->increment('comments_count');

            return $comment->load('author');
        });
    }

    public function editComment(User $actor, Comment $comment, string $body): Comment
    {
        if ($comment->author_user_id !== $actor->id || $comment->state !== 'visible') {
            throw new AuthorizationException('You cannot edit this comment.');
        }

        $cleanBody = trim(strip_tags($body));
        if ($cleanBody === '' || mb_strlen($cleanBody) > 1000) {
            throw ValidationException::withMessages(['body' => ['Comment must be between 1 and 1,000 characters.']]);
        }

        $comment->update([
            'body' => $cleanBody,
            'edited_at_utc' => now()->utc(),
        ]);

        return $comment;
    }

    public function removeComment(User $actor, Comment $comment, ?string $reason = null): Comment
    {
        $post = $comment->relationLoaded('post') ? $comment->post : Post::query()->findOrFail($comment->post_id);

        $isAuthor = $actor->id === $comment->author_user_id;
        $isPostCreator = $actor->id === $post->creator_user_id;
        $isModerator = $actor->hasStaffCapability('moderation');

        if (! $isAuthor && ! $isPostCreator && ! $isModerator) {
            throw new AuthorizationException('You do not have permission to remove this comment.');
        }

        $nextState = $isAuthor
            ? 'deleted_by_author'
            : ($isPostCreator ? 'removed_by_creator' : 'removed_by_moderator');

        if ($comment->state === 'visible') {
            DB::transaction(function () use ($comment, $post, $actor, $nextState, $reason): void {
                $comment->update([
                    'state' => $nextState,
                    'deleted_at_utc' => now()->utc(),
                    'removed_by_user_id' => $actor->id,
                    'removal_reason' => $reason,
                ]);
                Post::query()->where('id', $post->id)->where('comments_count', '>', 0)->decrement('comments_count');
            });
        }

        return $comment;
    }

    /**
     * PRD Section 08 Block and visibility policy:
     * Removes mutual follows, prevents future discovery/access, and queues subscription cancellation/refund review if active.
     */
    public function blockUser(User $blocker, User $target, ?string $reason = null): void
    {
        if ($blocker->id === $target->id || $target->is_staff_admin) {
            throw ValidationException::withMessages(['target' => ['This account cannot be blocked.']]);
        }

        DB::transaction(function () use ($blocker, $target, $reason): void {
            DB::table('user_blocks')->insertOrIgnore([
                'blocker_user_id' => $blocker->id,
                'blocked_user_id' => $target->id,
                'reason' => $reason,
                'created_at' => now()->utc(),
            ]);

            $this->unfollow($blocker, $target);
            $this->unfollow($target, $blocker);

            // Check if either party holds an active subscription to the other -> queue commercial review
            $hasActiveSub = $this->entitlementService->hasActiveSubscription($blocker, $target->id)
                || $this->entitlementService->hasActiveSubscription($target, $blocker->id);

            if ($hasActiveSub) {
                $this->outboxRecorder->record(
                    eventType: 'BlockTriggeredSubscriptionReview',
                    aggregateType: 'user_block',
                    aggregatePublicId: $target->public_id,
                    payload: [
                        'blocker_public_id' => $blocker->public_id,
                        'blocked_public_id' => $target->public_id,
                    ],
                    actorPublicId: $blocker->public_id,
                );
            }
        });
    }

    public function unblockUser(User $blocker, User $target): void
    {
        DB::table('user_blocks')
            ->where('blocker_user_id', $blocker->id)
            ->where('blocked_user_id', $target->id)
            ->delete();
    }

    public function setMute(User $muter, User $target, bool $mute): void
    {
        if ($muter->id === $target->id) {
            return;
        }
        if ($mute) {
            DB::table('user_mutes')->insertOrIgnore([
                'muter_user_id' => $muter->id,
                'muted_user_id' => $target->id,
                'created_at' => now()->utc(),
            ]);
        } else {
            DB::table('user_mutes')
                ->where('muter_user_id', $muter->id)
                ->where('muted_user_id', $target->id)
                ->delete();
        }
    }

    /**
     * PRD SOC-01 & SOC-03: Stable cursor-paginated Following feed + active 24h story rings.
     *
     * @return array{posts: list<array<string, mixed>>, story_groups: list<array<string, mixed>>, next_cursor: ?string}
     */
    public function buildFollowingFeed(User $viewer, ?string $cursor = null, int $limit = 15): array
    {
        $limit = max(1, min(30, $limit));

        $followedCreatorIds = DB::table('follows')
            ->where('follower_user_id', $viewer->id)
            ->pluck('creator_user_id')
            ->all();

        $subscribedCreatorIds = DB::table('entitlements')
            ->where('user_id', $viewer->id)
            ->where('grant_type', 'subscription')
            ->whereIn('status', ['active', 'grace'])
            ->where(function ($q) {
                $q->whereNull('expires_at_utc')->orWhere('expires_at_utc', '>', now()->utc());
            })
            ->pluck('creator_user_id')
            ->all();

        $eligibleCreatorIds = array_values(array_unique(array_merge(
            $followedCreatorIds,
            $subscribedCreatorIds,
            $viewer->isApprovedCreator() ? [$viewer->id] : []
        )));

        $excludedIds = $this->excludedUserIdsFor($viewer);
        $eligibleCreatorIds = array_values(array_diff($eligibleCreatorIds, $excludedIds));

        if ($eligibleCreatorIds === []) {
            return ['posts' => [], 'story_groups' => [], 'next_cursor' => null];
        }

        $query = Post::query()
            ->with(['creator.creatorProfile', 'mediaAssets', 'category'])
            ->whereIn('creator_user_id', $eligibleCreatorIds)
            ->where('state', 'published')
            ->whereHas('creator', fn ($q) => $q->whereIn('account_state', ['active', 'restricted']));

        // Stable composite cursor: base64("timestamp_iso|post_id")
        if ($cursor !== null && $cursor !== '') {
            $decoded = base64_decode($cursor, true);
            if (is_string($decoded) && str_contains($decoded, '|')) {
                [$cursorIso, $cursorId] = explode('|', $decoded, 2);
                $cursorTime = Carbon::parse($cursorIso)->utc();
                $cid = (int) $cursorId;
                $query->where(function ($q) use ($cursorTime, $cid) {
                    $q->where('published_at_utc', '<', $cursorTime)
                        ->orWhere(function ($q2) use ($cursorTime, $cid) {
                            $q2->where('published_at_utc', '=', $cursorTime)
                                ->where('id', '<', $cid);
                        });
                });
            }
        }

        $rows = $query
            ->orderByDesc('published_at_utc')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        $hasMore = $rows->count() > $limit;
        $slice = $rows->take($limit);

        $postIds = $slice->pluck('id')->all();
        $likedIds = $postIds === [] ? [] : DB::table('post_likes')
            ->where('user_id', $viewer->id)
            ->whereIn('post_id', $postIds)
            ->pluck('post_id')
            ->flip()
            ->all();
        $bookmarkedIds = $postIds === [] ? [] : DB::table('post_bookmarks')
            ->where('user_id', $viewer->id)
            ->whereIn('post_id', $postIds)
            ->pluck('post_id')
            ->flip()
            ->all();

        $serializedPosts = $slice->map(fn (Post $p) => $this->postPublishingService->serializeForViewer(
            post: $p,
            viewer: $viewer,
            previewAsFan: false,
            viewerInteractions: [
                'liked' => isset($likedIds[$p->id]),
                'bookmarked' => isset($bookmarkedIds[$p->id]),
            ],
        ))->values()->all();

        $nextCursor = null;
        if ($hasMore) {
            /** @var Post $last */
            $last = $slice->last();
            $nextCursor = base64_encode(($last->published_at_utc?->toIso8601String() ?? '').'|'.$last->id);
        }

        // Active 24h stories grouped by creator
        $activeStories = Story::query()
            ->with(['creator.creatorProfile', 'mediaAsset'])
            ->whereIn('creator_user_id', $eligibleCreatorIds)
            ->where('state', 'published')
            ->where('expires_at_utc', '>', now()->utc())
            ->orderBy('published_at_utc')
            ->get();

        $storyGroups = $activeStories
            ->groupBy('creator_user_id')
            ->map(function ($creatorStories) use ($viewer) {
                /** @var Story $first */
                $first = $creatorStories->first();

                return [
                    'creator' => [
                        'public_id' => $first->creator->public_id,
                        'display_name' => $first->creator->display_name,
                        'username' => $first->creator->username,
                    ],
                    'items' => $creatorStories
                        ->map(fn (Story $s) => $this->storyPublishingService->serializeForViewer($s, $viewer))
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();

        return [
            'posts' => $serializedPosts,
            'story_groups' => $storyGroups,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * PRD SOC-01 & SOC-02: Deterministic Discover & safe public search (never indexes locked captions or private messages).
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function discoverCreators(?User $viewer, array $filters = []): array
    {
        $excludedIds = $viewer !== null ? $this->excludedUserIdsFor($viewer) : [];
        $search = trim((string) ($filters['q'] ?? ''));
        $categorySlug = trim((string) ($filters['category'] ?? ''));
        $profileMode = trim((string) ($filters['profile_mode'] ?? ''));
        $currentlyLive = filter_var($filters['currently_live'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $query = CreatorProfile::query()
            ->with(['user', 'category', 'avatarMedia', 'coverMedia'])
            ->whereHas('user', function ($q) use ($excludedIds) {
                $q->where('primary_role', 'creator')
                    ->where('creator_review_state', 'approved')
                    ->whereIn('account_state', ['active', 'restricted']);
                if ($excludedIds !== []) {
                    $q->whereNotIn('id', $excludedIds);
                }
            });

        if ($categorySlug !== '') {
            $query->whereHas('category', fn ($q) => $q->where('slug', $categorySlug)->where('is_active', true));
        }

        if (in_array($profileMode, ['free', 'subscription'], true)) {
            $query->where('profile_mode', $profileMode);
        }

        if ($currentlyLive) {
            $query->whereExists(function ($sub): void {
                $sub->select(DB::raw(1))
                    ->from('live_sessions')
                    ->whereColumn('live_sessions.creator_user_id', 'creator_profiles.user_id')
                    ->whereIn('live_sessions.status', ['live', 'reconnecting']);
            });
        }

        if ($search !== '') {
            $norm = strtolower($search);
            $query->where(function ($outer) use ($norm) {
                $outer->whereHas('user', function ($uq) use ($norm) {
                    $uq->where('username_normalized', 'like', "%{$norm}%")
                        ->orWhereRaw('LOWER(display_name) LIKE ?', ["%{$norm}%"]);
                })
                // Only search PUBLIC_FREE published post captions or tags — NEVER locked subscriber/PPV captions!
                ->orWhereExists(function ($sub) use ($norm) {
                    $sub->select(DB::raw(1))
                        ->from('posts')
                        ->whereColumn('posts.creator_user_id', 'creator_profiles.user_id')
                        ->where('posts.state', 'published')
                        ->where('posts.access_mode', 'public_free')
                        ->where(function ($pq) use ($norm) {
                            $pq->whereRaw('LOWER(posts.caption) LIKE ?', ["%{$norm}%"])
                                ->orWhereRaw('LOWER(CAST(posts.tags AS CHAR)) LIKE ?', ["%{$norm}%"]);
                        });
                });
            });
        }

        $liveCreatorIds = DB::table('live_sessions')
            ->whereIn('status', ['live', 'reconnecting'])
            ->pluck('creator_user_id')
            ->flip()
            ->all();

        $followedSet = [];
        if ($viewer !== null) {
            $followedSet = DB::table('follows')
                ->where('follower_user_id', $viewer->id)
                ->pluck('creator_user_id')
                ->flip()
                ->all();
        }

        $mediaPipeline = app(\App\Domains\Content\Services\MediaPipelineService::class);

        return $query
            ->orderByDesc('is_featured')
            ->orderByDesc('followers_count')
            ->orderByDesc('id')
            ->limit(36)
            ->get()
            ->map(fn (CreatorProfile $cp) => [
                'public_id' => $cp->user->public_id,
                'display_name' => $cp->user->display_name,
                'username' => $cp->user->username,
                'headline' => $cp->headline,
                'bio' => $cp->bio,
                'avatar_url' => $mediaPipeline->signedProfileAssetUrl($cp->avatarMedia, $viewer, $cp->user->public_id),
                'cover_url' => $mediaPipeline->signedProfileAssetUrl($cp->coverMedia, $viewer, $cp->user->public_id),
                'profile_mode' => $cp->profile_mode,
                'is_currently_live' => isset($liveCreatorIds[$cp->user_id]),
                'is_verified_badge' => $cp->is_verified_badge,
                'is_featured' => $cp->is_featured,
                'followers_count' => $cp->followers_count,
                'posts_count' => $cp->posts_count,
                'category' => $cp->category ? [
                    'public_id' => $cp->category->public_id,
                    'name' => $cp->category->name,
                    'slug' => $cp->category->slug,
                ] : null,
                'is_following' => isset($followedSet[$cp->user_id]),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private function excludedUserIdsFor(User $viewer): array
    {
        $blockedOutgoing = DB::table('user_blocks')
            ->where('blocker_user_id', $viewer->id)
            ->pluck('blocked_user_id')
            ->all();

        $blockedIncoming = DB::table('user_blocks')
            ->where('blocked_user_id', $viewer->id)
            ->pluck('blocker_user_id')
            ->all();

        $muted = DB::table('user_mutes')
            ->where('muter_user_id', $viewer->id)
            ->pluck('muted_user_id')
            ->all();

        return array_values(array_unique(array_merge($blockedOutgoing, $blockedIncoming, $muted)));
    }
}
