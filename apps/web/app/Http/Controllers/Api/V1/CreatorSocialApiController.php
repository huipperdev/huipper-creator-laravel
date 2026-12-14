<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Content\Services\PostPublishingService;
use App\Domains\Content\Services\StoryPublishingService;
use App\Domains\Creator\Models\Category;
use App\Domains\Creator\Services\CreatorOnboardingService;
use App\Domains\ModerationSupport\Services\ModerationService;
use App\Domains\Social\Services\SocialGraphService;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class CreatorSocialApiController extends Controller
{
    public function __construct(
        private readonly CreatorOnboardingService $creatorOnboarding,
        private readonly SocialGraphService $socialGraph,
        private readonly PostPublishingService $postPublishing,
        private readonly StoryPublishingService $storyPublishing,
        private readonly ContentEntitlementService $entitlementService,
        private readonly ModerationService $moderationService,
    ) {}

    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Category $c) => [
                'public_id' => $c->public_id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
            ]);

        return ApiResponse::success($categories);
    }

    public function creators(Request $request): JsonResponse
    {
        $viewer = $this->resolveOptionalViewer($request);
        $creators = $this->socialGraph->discoverCreators($viewer, [
            'q' => $request->query('q'),
            'category' => $request->query('category'),
            'profile_mode' => $request->query('profile_mode'),
        ]);

        return ApiResponse::success($creators);
    }

    public function showCreator(Request $request, string $usernameOrPublicId): JsonResponse
    {
        $viewer = $this->resolveOptionalViewer($request);
        $norm = strtolower(trim($usernameOrPublicId));

        $creator = User::query()
            ->with(['creatorProfile.category', 'creatorProfile.avatarMedia', 'creatorProfile.coverMedia'])
            ->where(function ($q) use ($norm, $usernameOrPublicId) {
                $q->where('username_normalized', $norm)
                    ->orWhere('public_id', $usernameOrPublicId);
            })
            ->first();

        $redirectedFrom = null;
        if ($creator === null) {
            $redirectUserId = DB::table('creator_username_redirects')
                ->where('old_username_normalized', $norm)
                ->value('user_id');
            if ($redirectUserId !== null) {
                $creator = User::query()->with(['creatorProfile.category', 'creatorProfile.avatarMedia', 'creatorProfile.coverMedia'])->find($redirectUserId);
                $redirectedFrom = $usernameOrPublicId;
            }
        }

        if ($creator === null || ! $creator->isApprovedCreator()) {
            return ApiResponse::error('UNAVAILABLE', 'Creator profile is unavailable.', 404);
        }

        if ($this->entitlementService->isBlockedBetween($viewer, $creator->id)) {
            return ApiResponse::error('UNAVAILABLE', 'Creator profile is unavailable.', 404);
        }

        $posts = Post::query()
            ->with(['creator.creatorProfile', 'mediaAssets', 'category'])
            ->where('creator_user_id', $creator->id)
            ->where('state', 'published')
            ->orderByDesc('published_at_utc')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (Post $p) => $this->postPublishing->serializeForViewer($p, $viewer))
            ->values();

        $stories = Story::query()
            ->with(['creator.creatorProfile', 'mediaAsset'])
            ->where('creator_user_id', $creator->id)
            ->where('state', 'published')
            ->where('expires_at_utc', '>', now()->utc())
            ->orderBy('published_at_utc')
            ->get()
            ->map(fn (Story $s) => $this->storyPublishing->serializeForViewer($s, $viewer))
            ->values();

        $cp = $creator->creatorProfile;

        $mediaPipeline = app(\App\Domains\Content\Services\MediaPipelineService::class);
        $avatarUrl = $mediaPipeline->signedProfileAssetUrl($cp?->avatarMedia, $viewer, $creator->public_id);
        $coverUrl = $mediaPipeline->signedProfileAssetUrl($cp?->coverMedia, $viewer, $creator->public_id);

        return ApiResponse::success([
            'redirected_from' => $redirectedFrom,
            'canonical_username' => $creator->username,
            'creator' => [
                'public_id' => $creator->public_id,
                'display_name' => $creator->display_name,
                'username' => $creator->username,
                'headline' => $cp?->headline,
                'bio' => $cp?->bio,
                'avatar_url' => $avatarUrl,
                'cover_url' => $coverUrl,
                'profile_mode' => $cp?->profile_mode ?? 'free',
                'is_verified_badge' => (bool) ($cp?->is_verified_badge ?? false),
                'external_links' => $cp?->external_links ?? [],
                'location_label' => ($cp?->location_visible ?? false) ? $cp?->location_label : null,
                'followers_count' => $cp?->followers_count ?? 0,
                'posts_count' => $cp?->posts_count ?? 0,
                'category' => $cp?->category ? [
                    'public_id' => $cp->category->public_id,
                    'name' => $cp->category->name,
                    'slug' => $cp->category->slug,
                ] : null,
                'viewer_state' => [
                    'is_following' => $this->entitlementService->isFollowing($viewer, $creator->id),
                    'is_subscribed' => $this->entitlementService->hasActiveSubscription($viewer, $creator->id),
                ],
            ],
            'stories' => $stories,
            'posts' => $posts,
        ]);
    }

    public function applyForCreator(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'requested_display_name' => ['required', 'string', 'min:2', 'max:80'],
            'requested_username' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[A-Za-z0-9_]+$/'],
            'bio' => ['required', 'string', 'min:20', 'max:1500'],
            'country_code' => ['required', 'string', 'size:2'],
            'category_public_id' => ['nullable', 'string'],
            'verification_evidence_media_public_id' => ['nullable', 'string'],
            'creator_terms_accepted' => ['required', 'accepted'],
            'community_rules_accepted' => ['required', 'accepted'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $application = $this->creatorOnboarding->submitApplication($user, $validated, $request);

        return ApiResponse::success([
            'application_public_id' => $application->public_id,
            'status' => $application->status,
            'user' => $user->fresh()?->toSessionPayload(),
        ], 201);
    }

    public function updateCreatorProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'display_name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'username' => ['sometimes', 'string', 'min:3', 'max:32', 'regex:/^[A-Za-z0-9_]+$/'],
            'category_public_id' => ['nullable', 'string'],
            'headline' => ['nullable', 'string', 'max:140'],
            'bio' => ['nullable', 'string', 'max:1500'],
            'avatar_media_public_id' => ['nullable', 'string'],
            'cover_media_public_id' => ['nullable', 'string'],
            'crop_focal_metadata' => ['nullable', 'array'],
            'external_links' => ['nullable', 'array', 'max:5'],
            'location_label' => ['nullable', 'string', 'max:80'],
            'location_visible' => ['sometimes', 'boolean'],
            'profile_mode' => ['sometimes', 'string', 'in:free,subscription'],
            'message_policy' => ['sometimes', 'string', 'in:off,free_eligible,subscribers_only,paid_sending'],
            'paid_send_subscriber_exempt' => ['sometimes', 'boolean'],
            'paid_message_send_price_minor' => ['nullable', 'integer', 'min:100', 'max:50000'],
            'call_policy' => ['sometimes', 'string', 'in:off,approved_contacts,subscribers_only'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $profile = $this->creatorOnboarding->updateProfile($creator, $validated);

        return ApiResponse::success([
            'profile_public_id' => $profile->public_id,
            'username' => $creator->fresh()?->username,
            'profile_mode' => $profile->profile_mode,
        ]);
    }

    public function follow(Request $request, string $creatorPublicId): JsonResponse
    {
        /** @var User $fan */
        $fan = $request->user();
        $creator = User::query()->where('public_id', $creatorPublicId)->firstOrFail();
        $this->socialGraph->follow($fan, $creator);

        return ApiResponse::success(['following' => true]);
    }

    public function unfollow(Request $request, string $creatorPublicId): JsonResponse
    {
        /** @var User $fan */
        $fan = $request->user();
        $creator = User::query()->where('public_id', $creatorPublicId)->firstOrFail();
        $this->socialGraph->unfollow($fan, $creator);

        return ApiResponse::success(['following' => false]);
    }

    public function block(Request $request, string $userPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::query()->where('public_id', $userPublicId)->firstOrFail();
        $this->socialGraph->blockUser($actor, $target, $request->input('reason'));

        return ApiResponse::success(['blocked' => true]);
    }

    public function unblock(Request $request, string $userPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::query()->where('public_id', $userPublicId)->firstOrFail();
        $this->socialGraph->unblockUser($actor, $target);

        return ApiResponse::success(['blocked' => false]);
    }

    public function mute(Request $request, string $userPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::query()->where('public_id', $userPublicId)->firstOrFail();
        $this->socialGraph->setMute($actor, $target, true);

        return ApiResponse::success(['muted' => true]);
    }

    public function unmute(Request $request, string $userPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::query()->where('public_id', $userPublicId)->firstOrFail();
        $this->socialGraph->setMute($actor, $target, false);

        return ApiResponse::success(['muted' => false]);
    }

    public function feed(Request $request): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $feed = $this->socialGraph->buildFollowingFeed(
            viewer: $viewer,
            cursor: $request->query('cursor'),
            limit: (int) $request->query('limit', 15),
        );

        return ApiResponse::success(
            data: [
                'posts' => $feed['posts'],
                'story_groups' => $feed['story_groups'],
            ],
            meta: ['next_cursor' => $feed['next_cursor']],
        );
    }

    public function bookmarks(Request $request): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();

        $postIds = DB::table('post_bookmarks')
            ->where('user_id', $viewer->id)
            ->orderByDesc('id')
            ->limit(50)
            ->pluck('post_id')
            ->all();

        $posts = Post::query()
            ->with(['creator.creatorProfile', 'mediaAssets', 'category'])
            ->whereIn('id', $postIds)
            ->where('state', 'published')
            ->get()
            ->filter(fn (Post $p) => ! $this->entitlementService->isBlockedBetween($viewer, $p->creator_user_id))
            ->map(fn (Post $p) => $this->postPublishing->serializeForViewer(
                post: $p,
                viewer: $viewer,
                viewerInteractions: ['bookmarked' => true],
            ))
            ->values();

        return ApiResponse::success($posts);
    }

    public function report(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_type' => ['required', 'string', 'in:creator_profile,post,story,comment,message,live_session'],
            'target_public_id' => ['required', 'string'],
            'reason_code' => ['required', 'string', 'max:60'],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $reporter */
        $reporter = $request->user();
        $report = $this->moderationService->submitReport($reporter, $validated);

        return ApiResponse::success([
            'report_public_id' => $report->public_id,
            'status' => $report->status,
            'priority' => $report->priority,
        ], 201);
    }

    public function submitAppeal(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'moderation_action_public_id' => ['required', 'string'],
            'appeal_statement' => ['required', 'string', 'min:10', 'max:1500'],
        ]);

        /** @var User $appellant */
        $appellant = $request->user();
        $action = \App\Domains\ModerationSupport\Models\ModerationAction::query()
            ->where('public_id', $validated['moderation_action_public_id'])
            ->firstOrFail();

        $appeal = $this->moderationService->submitAppeal($appellant, $action, $validated['appeal_statement']);

        return ApiResponse::success([
            'appeal_public_id' => $appeal->public_id,
            'status' => $appeal->status,
        ], 201);
    }

    private function resolveOptionalViewer(Request $request): ?User
    {
        if ($request->bearerToken() !== null) {
            $pat = PersonalAccessToken::findToken($request->bearerToken());
            if ($pat !== null && ($pat->expires_at === null || $pat->expires_at->isFuture())) {
                $tokenable = $pat->tokenable;
                if ($tokenable instanceof User && $tokenable->isOperational()) {
                    return $tokenable;
                }
            }

            return null;
        }

        $user = $request->user();
        if ($user instanceof User && $user->isOperational()) {
            return $user;
        }

        return null;
    }
}
