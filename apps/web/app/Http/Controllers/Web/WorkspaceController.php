<?php

namespace App\Http\Controllers\Web;

use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Content\Services\MediaPipelineService;
use App\Domains\Content\Services\PostPublishingService;
use App\Domains\Content\Services\StoryPublishingService;
use App\Domains\Creator\Models\Category;
use App\Domains\Creator\Models\CreatorApplication;
use App\Domains\Creator\Services\CreatorOnboardingService;
use App\Domains\Identity\Models\UserDevice;
use App\Domains\ModerationSupport\Services\ModerationService;
use App\Domains\Social\Models\Comment;
use App\Domains\Social\Services\SocialGraphService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function __construct(
        private readonly SocialGraphService $socialGraph,
        private readonly CreatorOnboardingService $creatorOnboarding,
        private readonly MediaPipelineService $mediaPipeline,
        private readonly PostPublishingService $postPublishing,
        private readonly StoryPublishingService $storyPublishing,
        private readonly ModerationService $moderationService,
    ) {}

    public function feed(Request $request): Response
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $feed = $this->socialGraph->buildFollowingFeed($viewer, $request->query('cursor'), 15);

        return Inertia::render('Workspace/Feed', [
            'posts' => $feed['posts'],
            'storyGroups' => $feed['story_groups'],
            'nextCursor' => $feed['next_cursor'],
        ]);
    }

    public function library(Request $request): Response
    {
        /** @var User $viewer */
        $viewer = $request->user();

        $bookmarkedIds = DB::table('post_bookmarks')
            ->where('user_id', $viewer->id)
            ->orderByDesc('id')
            ->limit(40)
            ->pluck('post_id')
            ->all();

        $bookmarks = Post::query()
            ->with(['creator.creatorProfile', 'mediaAssets', 'category'])
            ->whereIn('id', $bookmarkedIds)
            ->where('state', 'published')
            ->get()
            ->map(fn (Post $p) => $this->postPublishing->serializeForViewer(
                post: $p,
                viewer: $viewer,
                viewerInteractions: ['bookmarked' => true],
            ))
            ->values();

        return Inertia::render('Workspace/Library', [
            'bookmarks' => $bookmarks,
        ]);
    }

    public function creatorAudience(Request $request): Response
    {
        /** @var User $creator */
        $creator = $request->user();
        abort_unless($creator->isApprovedCreator(), 403, 'Audience requires an approved creator profile.');

        $subscribers = \App\Domains\Subscription\Models\Subscription::query()
            ->with(['fan:id,public_id,username,display_name', 'planVersion:id,interval,price_minor,currency'])
            ->where('creator_user_id', $creator->id)
            ->whereIn('status', ['active', 'grace', 'canceled_at_period_end'])
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn ($s): array => [
                'public_id' => $s->public_id,
                'fan_public_id' => $s->fan?->public_id,
                'fan_username' => $s->fan?->username ?? 'fan',
                'fan_display_name' => $s->fan?->display_name ?? 'Fan',
                'interval' => $s->planVersion?->interval ?? 'monthly',
                'status' => $s->status,
                'paid_through_at_utc' => $s->paid_through_at_utc?->utc()->toIso8601String(),
            ]);

        $followers = DB::table('follows')
            ->join('users', 'users.id', '=', 'follows.follower_user_id')
            ->where('follows.creator_user_id', $creator->id)
            ->orderByDesc('follows.created_at')
            ->limit(100)
            ->get(['users.public_id', 'users.username', 'users.display_name', 'follows.created_at'])
            ->map(fn ($f): array => [
                'public_id' => $f->public_id,
                'username' => $f->username,
                'display_name' => $f->display_name,
                'followed_at_utc' => (string) $f->created_at,
            ]);

        return Inertia::render('Workspace/Audience', [
            'subscribers' => $subscribers,
            'followers' => $followers,
        ]);
    }

    public function showCreatorApplication(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $latestApp = CreatorApplication::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->first();

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['public_id', 'name', 'slug']);

        return Inertia::render('Workspace/CreatorApply', [
            'categories' => $categories,
            'latestApplication' => $latestApp ? [
                'public_id' => $latestApp->public_id,
                'status' => $latestApp->status,
                'requested_display_name' => $latestApp->requested_display_name,
                'requested_username' => $latestApp->requested_username,
                'bio' => $latestApp->bio,
                'country_code' => $latestApp->country_code,
                'latest_reviewer_feedback' => $latestApp->latest_reviewer_feedback,
                'submitted_at_utc' => $latestApp->submitted_at_utc?->toIso8601String(),
            ] : null,
        ]);
    }

    public function submitCreatorApplication(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'requested_display_name' => ['required', 'string', 'min:2', 'max:80'],
            'requested_username' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[A-Za-z0-9_]+$/'],
            'bio' => ['required', 'string', 'min:20', 'max:1500'],
            'country_code' => ['required', 'string', 'size:2'],
            'category_public_id' => ['nullable', 'string'],
            'creator_terms_accepted' => ['required', 'accepted'],
            'community_rules_accepted' => ['required', 'accepted'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->creatorOnboarding->submitApplication($user, $validated, $request);

        return back()->with('success', 'Creator application submitted for admin review.');
    }

    public function studio(Request $request): Response
    {
        /** @var User $creator */
        $creator = $request->user();
        abort_unless($creator->isApprovedCreator(), 403, 'Creator Studio requires an approved creator profile.');

        $creator->load('creatorProfile.category');
        $cp = $creator->creatorProfile;

        $posts = Post::query()
            ->with(['mediaAssets', 'category'])
            ->where('creator_user_id', $creator->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (Post $p) => $this->postPublishing->serializeForViewer($p, $creator));

        $stories = Story::query()
            ->with('mediaAsset')
            ->where('creator_user_id', $creator->id)
            ->whereNotIn('state', ['deleted', 'removed'])
            ->orderByDesc('published_at_utc')
            ->limit(25)
            ->get()
            ->map(fn (Story $s) => [
                'public_id' => $s->public_id,
                'caption' => $s->caption,
                'access_mode' => $s->access_mode,
                'views_count' => $s->views_count,
                'is_active' => $s->isActiveNow(),
                'expires_at_utc' => $s->expires_at_utc?->toIso8601String(),
                'archive_until_utc' => $s->archive_until_utc?->toIso8601String(),
            ]);

        $readyAssets = MediaAsset::query()
            ->where('owner_user_id', $creator->id)
            ->where('processing_state', 'ready')
            ->where('moderation_state', 'approved')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (MediaAsset $m) => [
                'public_id' => $m->public_id,
                'purpose' => $m->purpose,
                'media_kind' => $m->media_kind,
                'detected_mime' => $m->detected_mime,
                'source_bytes' => $m->source_bytes,
                'exif_stripped' => $m->exif_stripped,
            ]);

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['public_id', 'name', 'slug']);

        return Inertia::render('Workspace/Studio', [
            'profile' => [
                'display_name' => $creator->display_name,
                'username' => $creator->username,
                'headline' => $cp?->headline ?? '',
                'bio' => $cp?->bio ?? '',
                'category_public_id' => $cp?->category?->public_id ?? '',
                'profile_mode' => $cp?->profile_mode ?? 'free',
                'message_policy' => $cp?->message_policy ?? 'free_eligible',
                'call_policy' => $cp?->call_policy ?? 'off',
                'followers_count' => $cp?->followers_count ?? 0,
                'posts_count' => $cp?->posts_count ?? 0,
            ],
            'posts' => $posts,
            'stories' => $stories,
            'readyAssets' => $readyAssets,
            'categories' => $categories,
        ]);
    }

    public function updateCreatorProfile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'min:2', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[A-Za-z0-9_]+$/'],
            'category_public_id' => ['nullable', 'string'],
            'headline' => ['nullable', 'string', 'max:140'],
            'bio' => ['nullable', 'string', 'max:1500'],
            'profile_mode' => ['required', 'string', 'in:free,subscription'],
            'message_policy' => ['required', 'string', 'in:off,free_eligible,subscribers_only,paid_sending'],
            'call_policy' => ['required', 'string', 'in:off,approved_contacts,subscribers_only'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $this->creatorOnboarding->updateProfile($creator, $validated);

        return back()->with('success', 'Creator profile updated.');
    }

    public function uploadStudioMedia(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'purpose' => ['required', 'string', 'in:post_image,post_video,story_photo,story_video,avatar,cover'],
            'file' => ['required', 'file', 'max:25600'],
            'alt_text' => ['nullable', 'string', 'max:300'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $file = $request->file('file');
        $bytes = (string) file_get_contents($file->getRealPath());

        $session = $this->mediaPipeline->initiateSession($creator, [
            'purpose' => $validated['purpose'],
            'original_filename' => $file->getClientOriginalName(),
            'declared_mime' => $file->getMimeType() ?? $file->getClientMimeType(),
            'byte_size' => strlen($bytes),
            'sha256_checksum' => hash('sha256', $bytes),
        ]);
        $this->mediaPipeline->writeChunk($creator, $session, $bytes);
        $asset = $this->mediaPipeline->finalizeSession($creator, $session, $validated['alt_text'] ?? null);

        return back()->with('success', "Media uploaded and processed ({$asset->public_id}).");
    }

    public function storeStudioPost(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'caption' => ['nullable', 'string', 'max:5000'],
            'teaser_text' => ['nullable', 'string', 'max:220'],
            'category_public_id' => ['nullable', 'string'],
            'access_mode' => ['required', 'string', 'in:public_free,followers_free,subscribers,ppv'],
            'ppv_price_minor' => ['nullable', 'integer', 'min:100', 'max:100000'],
            'comments_enabled' => ['sometimes', 'boolean'],
            'media_public_ids' => ['nullable', 'array', 'max:10'],
            'publish_action' => ['required', 'string', 'in:draft,schedule,publish'],
            'scheduled_for_utc' => ['nullable', 'date'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $post = $this->postPublishing->savePost($creator, $validated);

        return back()->with('success', "Post saved with status [{$post->state}].");
    }

    public function storeStudioStory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'media_public_id' => ['required', 'string'],
            'caption' => ['nullable', 'string', 'max:280'],
            'access_mode' => ['required', 'string', 'in:public_free,followers_free,subscribers'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $this->storyPublishing->publishStory($creator, $validated);

        return back()->with('success', 'Story published for 24 hours.');
    }

    public function follow(Request $request, string $creatorPublicId): RedirectResponse
    {
        /** @var User $fan */
        $fan = $request->user();
        $creator = User::query()->where('public_id', $creatorPublicId)->firstOrFail();
        $this->socialGraph->follow($fan, $creator);

        return back()->with('success', "Following @{$creator->username}.");
    }

    public function unfollow(Request $request, string $creatorPublicId): RedirectResponse
    {
        /** @var User $fan */
        $fan = $request->user();
        $creator = User::query()->where('public_id', $creatorPublicId)->firstOrFail();
        $this->socialGraph->unfollow($fan, $creator);

        return back()->with('success', "Unfollowed @{$creator->username}.");
    }

    public function toggleLike(Request $request, string $postPublicId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $this->socialGraph->setPostLike($actor, $post, $request->boolean('like', true));

        return back();
    }

    public function toggleBookmark(Request $request, string $postPublicId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $this->socialGraph->setPostBookmark($actor, $post, $request->boolean('bookmark', true));

        return back();
    }

    public function addComment(Request $request, string $postPublicId): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:1000'],
            'parent_public_id' => ['nullable', 'string'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $this->socialGraph->addComment($actor, $post, $validated['body'], $validated['parent_public_id'] ?? null);

        return back()->with('success', 'Comment posted.');
    }

    public function deleteComment(Request $request, string $commentPublicId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $comment = Comment::query()->where('public_id', $commentPublicId)->firstOrFail();
        $this->socialGraph->removeComment($actor, $comment);

        return back()->with('success', 'Comment removed.');
    }

    public function submitReport(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'target_type' => ['required', 'string', 'in:creator_profile,post,story,comment'],
            'target_public_id' => ['required', 'string'],
            'reason_code' => ['required', 'string', 'max:60'],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $reporter */
        $reporter = $request->user();
        $this->moderationService->submitReport($reporter, $validated);

        return back()->with('success', 'Report submitted to our moderation team.');
    }

    public function blockUser(Request $request, string $userPublicId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::query()->where('public_id', $userPublicId)->firstOrFail();
        $this->socialGraph->blockUser($actor, $target, $request->input('reason'));

        return redirect()->route('app.feed')->with('success', "Blocked @{$target->username}.");
    }

    public function settings(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $sessionId = $request->session()->getId();

        $devices = $user->devices()
            ->whereNull('revoked_at')
            ->orderByDesc('last_active_at')
            ->get()
            ->map(fn (UserDevice $d) => [
                'public_id' => $d->public_id,
                'device_name' => $d->device_name,
                'platform' => $d->platform,
                'ip_address' => $d->ip_address,
                'last_active_at' => $d->last_active_at?->toIso8601String(),
                'is_current' => $d->web_session_id === $sessionId,
            ])
            ->values();

        return Inertia::render('Workspace/Settings', [
            'devices' => $devices,
        ]);
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'min:2', 'max:80'],
            'theme_preference' => ['required', 'string', 'in:system,light,dark'],
            'presence_visible' => ['required', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->update($validated);

        return back()->with('success', 'Account preferences updated.');
    }

    public function revokeDevice(Request $request, string $devicePublicId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $device = UserDevice::query()->where('public_id', $devicePublicId)->firstOrFail();
        abort_unless($device->user_id === $user->id, 403);

        if ($device->personal_access_token_id !== null) {
            $user->tokens()->where('id', $device->personal_access_token_id)->delete();
        }
        $device->update(['revoked_at' => now()->utc(), 'push_token' => null]);

        return back()->with('success', 'Device session revoked.');
    }
}
