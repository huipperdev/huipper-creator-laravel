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
        $suggestedCreators = array_slice($this->socialGraph->discoverCreators($viewer, []), 0, 5);

        return Inertia::render('Workspace/Feed', [
            'posts' => $feed['posts'],
            'storyGroups' => $feed['story_groups'],
            'nextCursor' => $feed['next_cursor'],
            'suggestedCreators' => $suggestedCreators,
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
            'verification_evidence_media_public_id' => ['nullable', 'string', 'size:26'],
            'creator_terms_accepted' => ['required', 'accepted'],
            'community_rules_accepted' => ['required', 'accepted'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->creatorOnboarding->submitApplication($user, $validated, $request);

        return back()->with('success', 'Creator application submitted for admin review.');
    }

    public function uploadKycDocument(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $file = $request->file('file');
        $bytes = (string) file_get_contents($file->getRealPath());

        $session = $this->mediaPipeline->initiateSession($user, [
            'purpose' => 'verification_doc',
            'original_filename' => $file->getClientOriginalName(),
            'declared_mime' => $file->getMimeType() ?? $file->getClientMimeType(),
            'byte_size' => strlen($bytes),
            'sha256_checksum' => hash('sha256', $bytes),
        ]);
        $this->mediaPipeline->writeChunk($user, $session, $bytes);
        $asset = $this->mediaPipeline->finalizeSession($user, $session, 'Creator KYC evidence');

        return response()->json([
            'media_public_id' => $asset->public_id,
            'detected_mime' => $asset->detected_mime,
            'source_bytes' => $asset->source_bytes,
        ], 201);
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
                'media_kind' => $s->mediaAsset?->media_kind ?? 'image',
                'playback_url' => $s->mediaAsset !== null
                    ? $this->mediaPipeline->issueSignedPlaybackUrl($s->mediaAsset, $creator, 'story', $s->public_id)['url']
                    : null,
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

        $cohortAnalytics = null;
        if (app(\App\Domains\Operations\Services\PluginRuntimeRegistry::class)->isEnabled('creator-analytics-pro', false)) {
            $activeSubs = DB::table('subscriptions')
                ->where('creator_user_id', $creator->id)
                ->whereIn('status', ['active', 'canceled_at_period_end'])
                ->count();
            $cancelingSubs = DB::table('subscriptions')
                ->where('creator_user_id', $creator->id)
                ->where('cancel_at_period_end', true)
                ->count();
            $newSubs30d = DB::table('subscriptions')
                ->where('creator_user_id', $creator->id)
                ->where('created_at', '>=', now()->utc()->subDays(30))
                ->count();
            $revenue30dMinor = (int) DB::table('orders')
                ->where('creator_user_id', $creator->id)
                ->where('status', 'paid')
                ->where('paid_at_utc', '>=', now()->utc()->subDays(30))
                ->sum('gross_amount_minor');

            $cohortAnalytics = [
                'active_subscribers' => $activeSubs,
                'canceling_at_period_end' => $cancelingSubs,
                'new_subscribers_30d' => $newSubs30d,
                'gross_revenue_30d_formatted' => (new \App\Support\Money\Money($revenue30dMinor, 'USD'))->formatted(),
                'retention_rate_percent' => $activeSubs > 0
                    ? (int) round((($activeSubs - $cancelingSubs) / $activeSubs) * 100)
                    : 100,
            ];
        }

        return Inertia::render('Workspace/Studio', [
            'profile' => [
                'display_name' => $creator->display_name,
                'username' => $creator->username,
                'headline' => $cp?->headline ?? '',
                'bio' => $cp?->bio ?? '',
                'category_public_id' => $cp?->category?->public_id ?? '',
                'profile_mode' => $cp?->profile_mode ?? 'free',
                'message_policy' => $cp?->message_policy ?? 'free_eligible',
                'paid_message_send_price_minor' => $cp?->paid_message_send_price_minor ?? 500,
                'paid_send_subscriber_exempt' => (bool) ($cp?->paid_send_subscriber_exempt ?? false),
                'call_policy' => $cp?->call_policy ?? 'off',
                'location_label' => $cp?->location_label ?? '',
                'location_visible' => (bool) ($cp?->location_visible ?? false),
                'external_links_text' => collect($cp?->external_links ?? [])
                    ->map(fn ($l) => ($l['label'] ?? 'Link').'|'.($l['url'] ?? ''))
                    ->implode("\n"),
                'followers_count' => $cp?->followers_count ?? 0,
                'posts_count' => $cp?->posts_count ?? 0,
            ],
            'posts' => $posts,
            'stories' => $stories,
            'readyAssets' => $readyAssets,
            'categories' => $categories,
            'cohortAnalytics' => $cohortAnalytics,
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
            'paid_message_send_price_minor' => ['nullable', 'integer', 'min:100', 'max:50000'],
            'paid_send_subscriber_exempt' => ['nullable', 'boolean'],
            'call_policy' => ['required', 'string', 'in:off,approved_contacts,subscribers_only'],
            'location_label' => ['nullable', 'string', 'max:80'],
            'location_visible' => ['nullable', 'boolean'],
            'external_links_text' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $this->creatorOnboarding->updateProfile($creator, $validated);

        // Persist safe HTTPS external links & location visibility
        $links = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) ($validated['external_links_text'] ?? '')) ?: [] as $line) {
            $parts = array_map('trim', explode('|', $line, 2));
            $label = $parts[0] ?? '';
            $url = $parts[1] ?? ($parts[0] ?? '');
            if ($url !== '' && str_starts_with(strtolower($url), 'https://')) {
                $links[] = ['label' => $label !== '' && $label !== $url ? mb_substr($label, 0, 40) : 'Website', 'url' => $url];
            }
        }
        if ($creator->creatorProfile !== null) {
            $creator->creatorProfile->update([
                'location_label' => $validated['location_label'] ?? null,
                'location_visible' => (bool) ($validated['location_visible'] ?? false),
                'external_links' => array_slice($links, 0, 5),
            ]);
        }

        return back()->with('success', 'Creator profile updated.');
    }

    public function uploadStudioMedia(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'purpose' => ['required', 'string', 'in:post_image,post_video,story_photo,story_video,avatar,cover'],
            'file' => ['required', 'file', 'max:25600'],
            'alt_text' => ['nullable', 'string', 'max:300'],
            'focal_json' => ['nullable', 'string', 'max:500'],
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

        if (in_array($validated['purpose'], ['avatar', 'cover'], true) && $creator->creatorProfile !== null) {
            $focal = json_decode((string) ($validated['focal_json'] ?? '{}'), true);
            $currentMeta = is_array($creator->creatorProfile->crop_focal_metadata) ? $creator->creatorProfile->crop_focal_metadata : [];
            if (is_array($focal)) {
                $currentMeta[$validated['purpose']] = $focal;
            }
            $creator->creatorProfile->update([
                $validated['purpose'] === 'avatar' ? 'avatar_media_id' : 'cover_media_id' => $asset->id,
                'crop_focal_metadata' => $currentMeta,
            ]);
        }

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

    public function updateStudioPost(Request $request, string $postPublicId): RedirectResponse
    {
        $validated = $request->validate([
            'caption' => ['required', 'string', 'max:5000'],
            'teaser_text' => ['nullable', 'string', 'max:220'],
            'ppv_price_minor' => ['nullable', 'integer', 'min:100', 'max:100000'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $this->postPublishing->savePost($creator, array_merge([
            'access_mode' => $post->access_mode,
            'publish_action' => $post->state === 'draft' ? 'draft' : 'publish',
        ], $validated), $post);

        return back()->with('success', 'Post updated (new version recorded; existing buyer grants preserved).');
    }

    public function archiveOrDeleteStudioPost(Request $request, string $postPublicId): RedirectResponse
    {
        /** @var User $creator */
        $creator = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $updated = $this->postPublishing->archiveOrDelete($creator, $post, $request->boolean('hard_delete', false));

        return back()->with(
            'success',
            $updated->has_purchases
                ? 'Sold post archived from new discovery while preserving paid buyer access.'
                : "Post status updated to [{$updated->state}]."
        );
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
            'target_type' => ['required', 'string', 'in:creator_profile,post,story,comment,message,live_session'],
            'target_public_id' => ['required', 'string'],
            'reason_code' => ['required', 'string', 'max:60'],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $reporter */
        $reporter = $request->user();
        $this->moderationService->submitReport($reporter, $validated);

        return back()->with('success', 'Report submitted to our moderation team.');
    }

    public function submitModerationAppeal(Request $request): RedirectResponse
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

        $this->moderationService->submitAppeal($appellant, $action, $validated['appeal_statement']);

        return back()->with('success', 'Moderation appeal submitted for independent review.');
    }

    public function blockUser(Request $request, string $userPublicId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::query()->where('public_id', $userPublicId)->firstOrFail();
        $this->socialGraph->blockUser($actor, $target, $request->input('reason'));

        return redirect()->route('app.feed')->with('success', "Blocked @{$target->username}.");
    }

    public function unblockUser(Request $request, string $userPublicId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::query()->where('public_id', $userPublicId)->firstOrFail();
        $this->socialGraph->unblockUser($actor, $target);

        return back()->with('success', "Unblocked @{$target->username}.");
    }

    public function muteUser(Request $request, string $userPublicId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::query()->where('public_id', $userPublicId)->firstOrFail();
        $this->socialGraph->setMute($actor, $target, true);

        return back()->with('success', "Muted @{$target->username}.");
    }

    public function unmuteUser(Request $request, string $userPublicId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::query()->where('public_id', $userPublicId)->firstOrFail();
        $this->socialGraph->setMute($actor, $target, false);

        return back()->with('success', "Unmuted @{$target->username}.");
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

        $blockedUsers = DB::table('user_blocks')
            ->join('users', 'users.id', '=', 'user_blocks.blocked_user_id')
            ->where('user_blocks.blocker_user_id', $user->id)
            ->orderByDesc('user_blocks.created_at')
            ->get(['users.public_id', 'users.username', 'users.display_name'])
            ->map(fn ($u): array => [
                'public_id' => $u->public_id,
                'username' => $u->username,
                'display_name' => $u->display_name,
            ])
            ->values();

        $mutedUsers = DB::table('user_mutes')
            ->join('users', 'users.id', '=', 'user_mutes.muted_user_id')
            ->where('user_mutes.muter_user_id', $user->id)
            ->orderByDesc('user_mutes.created_at')
            ->get(['users.public_id', 'users.username', 'users.display_name'])
            ->map(fn ($u): array => [
                'public_id' => $u->public_id,
                'username' => $u->username,
                'display_name' => $u->display_name,
            ])
            ->values();

        $rawNotifPrefs = is_array($user->notification_preferences) ? $user->notification_preferences : [];

        return Inertia::render('Workspace/Settings', [
            'devices' => $devices,
            'pendingEmail' => $user->pending_email,
            'notificationPreferences' => [
                'social_in_app' => (bool) ($rawNotifPrefs['social_in_app'] ?? true),
                'social_email' => (bool) ($rawNotifPrefs['social_email'] ?? true),
                'social_push' => (bool) ($rawNotifPrefs['social_push'] ?? true),
                'messages_push' => (bool) ($rawNotifPrefs['messages_push'] ?? true),
                'commerce_email' => (bool) ($rawNotifPrefs['commerce_email'] ?? true),
                'marketing_email' => (bool) ($rawNotifPrefs['marketing_email'] ?? false),
            ],
            'blockedUsers' => $blockedUsers,
            'mutedUsers' => $mutedUsers,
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

    public function updateNotificationPreferences(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'social_in_app' => ['required', 'boolean'],
            'social_email' => ['required', 'boolean'],
            'social_push' => ['required', 'boolean'],
            'messages_push' => ['required', 'boolean'],
            'commerce_email' => ['required', 'boolean'],
            'marketing_email' => ['required', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->update(['notification_preferences' => $validated]);

        return back()->with('success', 'Notification preferences saved.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(10)->mixedCase()->numbers()],
        ]);

        /** @var User $user */
        $user = $request->user();
        if (! \Illuminate\Support\Facades\Hash::check($validated['current_password'], $user->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'current_password' => ['Current password is incorrect.'],
            ]);
        }

        $user->update(['password' => $validated['password']]);

        // Revoke other active web & mobile sessions while keeping current session active
        $user->tokens()->delete();
        UserDevice::query()
            ->where('user_id', $user->id)
            ->where(function ($q) use ($request): void {
                $q->whereNull('web_session_id')->orWhere('web_session_id', '!=', $request->session()->getId());
            })
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()->utc(), 'push_token' => null]);

        app(\App\Support\Audit\AuditLogger::class)->record(
            actor: $user,
            action: 'account.password_changed',
            targetType: 'user',
            targetPublicId: $user->public_id,
            reason: 'Self-service password update',
        );

        return back()->with('success', 'Password updated and other signed-in devices revoked.');
    }

    public function requestEmailChange(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_email' => ['required', 'string', 'email', 'max:190'],
        ]);

        /** @var User $user */
        $user = $request->user();
        if (! \Illuminate\Support\Facades\Hash::check($validated['current_password'], $user->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'current_password' => ['Current password is incorrect.'],
            ]);
        }

        $normalized = strtolower(trim($validated['new_email']));
        if (User::query()->where('email_normalized', $normalized)->where('id', '!=', $user->id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'new_email' => ['That email address is already in use.'],
            ]);
        }

        $plainToken = \Illuminate\Support\Str::random(64);
        $user->update([
            'pending_email' => trim($validated['new_email']),
            'pending_email_token_hash' => \Illuminate\Support\Facades\Hash::make($plainToken),
            'pending_email_expires_at' => now()->utc()->addHours(24),
        ]);

        $confirmUrl = url("/settings/email/confirm/{$plainToken}");
        $engagement = app(\App\Domains\Engagement\Services\NotificationAndSupportService::class);
        $engagement->sendBrandedEmail($validated['new_email'], 'email_change_notice', [
            'display_name' => $user->display_name,
            'message_body' => 'Please confirm your new email address using the link below (expires in 24 hours).',
            'action_url' => $confirmUrl,
            'action_label' => 'Confirm New Email Address',
        ]);
        // PRD Section 06: Send security notice to the old email address on email change request
        $engagement->sendBrandedEmail($user->email, 'email_change_notice', [
            'display_name' => $user->display_name,
            'message_body' => "A request was made to change your account email to {$validated['new_email']}. If you did not request this, update your password immediately and revoke active sessions.",
            'action_url' => url('/settings'),
            'action_label' => 'Review Account Security',
        ]);

        return back()->with('success', 'Confirmation link sent to your new email address.');
    }

    public function confirmEmailChange(Request $request, string $token): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (
            $user->pending_email === null
            || $user->pending_email_token_hash === null
            || $user->pending_email_expires_at === null
            || $user->pending_email_expires_at->isPast()
            || ! \Illuminate\Support\Facades\Hash::check($token, $user->pending_email_token_hash)
        ) {
            return redirect()->route('app.settings')->with('error', 'Email confirmation link is invalid or expired.');
        }

        $newEmail = $user->pending_email;
        $user->update([
            'email' => $newEmail,
            'email_verified_at' => now()->utc(),
            'account_state' => $user->account_state === 'unverified' ? 'active' : $user->account_state,
            'pending_email' => null,
            'pending_email_token_hash' => null,
            'pending_email_expires_at' => null,
        ]);

        app(\App\Support\Audit\AuditLogger::class)->record(
            actor: $user,
            action: 'account.email_changed',
            targetType: 'user',
            targetPublicId: $user->public_id,
            reason: 'Confirmed pending email change',
        );

        return redirect()->route('app.settings')->with('success', 'Email address updated and verified.');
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

    public function downloadPersonalDataExport(Request $request): \Illuminate\Http\Response
    {
        /** @var User $user */
        $user = $request->user();
        $payload = app(\App\Domains\Identity\Services\IdentityLifecycleService::class)
            ->buildPersonalDataExport($user);

        return response(
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            200,
            [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="huipper-personal-data-export.json"',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]
        );
    }

    public function deleteStory(Request $request, string $storyPublicId): RedirectResponse
    {
        $story = Story::query()->where('public_id', $storyPublicId)->firstOrFail();
        $this->storyPublishing->deleteStory($request->user(), $story);

        return back()->with('success', 'Story deleted.');
    }

    public function recordStoryView(Request $request, string $storyPublicId): \Illuminate\Http\JsonResponse
    {
        $story = Story::query()->where('public_id', $storyPublicId)->firstOrFail();
        $this->storyPublishing->recordUniqueView($story, $request->user());

        return response()->json(['ok' => true]);
    }

    public function updateComment(Request $request, string $commentPublicId): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:1000'],
        ]);

        $comment = Comment::query()->where('public_id', $commentPublicId)->firstOrFail();
        $this->socialGraph->editComment($request->user(), $comment, $validated['body']);

        return back()->with('success', 'Comment updated.');
    }
}
