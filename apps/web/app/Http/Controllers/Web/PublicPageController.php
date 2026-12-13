<?php

namespace App\Http\Controllers\Web;

use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Content\Services\MediaPipelineService;
use App\Domains\Content\Services\PostPublishingService;
use App\Domains\Content\Services\StoryPublishingService;
use App\Domains\Creator\Models\Category;
use App\Domains\Engagement\Models\CmsPage;
use App\Domains\Engagement\Services\NotificationAndSupportService;
use App\Domains\Identity\Services\IdentityLifecycleService;
use App\Domains\Operations\Services\PluginRuntimeRegistry;
use App\Domains\Realtime\Models\LiveSession;
use App\Domains\Social\Models\Comment;
use App\Domains\Social\Services\SocialGraphService;
use App\Domains\Subscription\Models\SubscriptionPlanVersion;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Support\Money\Money;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PublicPageController extends Controller
{
    public function __construct(
        private readonly SocialGraphService $socialGraph,
        private readonly PostPublishingService $postPublishing,
        private readonly StoryPublishingService $storyPublishing,
        private readonly ContentEntitlementService $entitlementService,
    ) {}

    public function home(Request $request): Response
    {
        $featuredCreators = array_slice($this->socialGraph->discoverCreators($request->user(), []), 0, 6);

        return Inertia::render('Public/Home', [
            'featuredCreators' => $featuredCreators,
        ]);
    }

    public function discover(Request $request): Response
    {
        $filters = [
            'q' => (string) $request->query('q', ''),
            'category' => (string) $request->query('category', ''),
            'profile_mode' => (string) $request->query('profile_mode', ''),
            'currently_live' => $request->boolean('currently_live', false),
        ];

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Category $c) => [
                'public_id' => $c->public_id,
                'name' => $c->name,
                'slug' => $c->slug,
            ]);

        return Inertia::render('Public/Discover', [
            'creators' => $this->socialGraph->discoverCreators($request->user(), $filters),
            'categories' => $categories,
            'filters' => $filters,
        ]);
    }

    public function creatorProfile(Request $request, string $username): Response|RedirectResponse
    {
        $viewer = $request->user();
        $norm = strtolower(trim($username));

        $creator = User::query()
            ->with(['creatorProfile.category', 'creatorProfile.avatarMedia', 'creatorProfile.coverMedia'])
            ->where('username_normalized', $norm)
            ->first();

        if ($creator === null) {
            $redirectUserId = DB::table('creator_username_redirects')
                ->where('old_username_normalized', $norm)
                ->value('user_id');

            if ($redirectUserId !== null) {
                $target = User::query()->find($redirectUserId);
                if ($target !== null && $target->isApprovedCreator()) {
                    return redirect()->route('creator.profile', ['username' => $target->username], 301);
                }
            }

            abort(404, 'Creator profile unavailable.');
        }

        if (! $creator->isApprovedCreator() || $this->entitlementService->isBlockedBetween($viewer, $creator->id)) {
            abort(404, 'Creator profile unavailable.');
        }

        $posts = Post::query()
            ->with(['creator.creatorProfile', 'mediaAssets', 'category'])
            ->where('creator_user_id', $creator->id)
            ->where('state', 'published')
            ->orderByDesc('published_at_utc')
            ->orderByDesc('id')
            ->limit(24)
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
        $mediaPipeline = app(MediaPipelineService::class);
        $avatarUrl = ($cp?->avatarMedia !== null && $cp->avatarMedia->processing_state === 'ready')
            ? $mediaPipeline->issueSignedPlaybackUrl($cp->avatarMedia, $viewer)
            : null;
        $coverUrl = ($cp?->coverMedia !== null && $cp->coverMedia->processing_state === 'ready')
            ? $mediaPipeline->issueSignedPlaybackUrl($cp->coverMedia, $viewer)
            : null;

        $plans = SubscriptionPlanVersion::query()
            ->where('creator_user_id', $creator->id)
            ->where('status', 'active')
            ->orderBy('price_minor')
            ->get()
            ->map(fn (SubscriptionPlanVersion $pv): array => [
                'public_id' => $pv->public_id,
                'interval' => $pv->interval,
                'price_minor' => $pv->price_minor,
                'currency' => $pv->currency,
                'price_formatted' => (new Money($pv->price_minor, $pv->currency))->formatted(),
            ])
            ->values();

        $isCurrentlyLive = LiveSession::query()
            ->where('creator_user_id', $creator->id)
            ->whereIn('status', ['live', 'reconnecting'])
            ->exists();

        return Inertia::render('Public/CreatorProfile', [
            'creator' => [
                'public_id' => $creator->public_id,
                'display_name' => $creator->display_name,
                'username' => $creator->username,
                'headline' => $cp?->headline,
                'bio' => $cp?->bio,
                'avatar_url' => $avatarUrl,
                'cover_url' => $coverUrl,
                'profile_mode' => $cp?->profile_mode ?? 'free',
                'is_currently_live' => $isCurrentlyLive,
                'is_verified_badge' => (bool) ($cp?->is_verified_badge ?? false),
                'verification_badge_note' => $cp?->verification_badge_note,
                'external_links' => $cp?->external_links ?? [],
                'location_label' => ($cp?->location_visible ?? false) ? $cp?->location_label : null,
                'followers_count' => $cp?->followers_count ?? 0,
                'posts_count' => $cp?->posts_count ?? 0,
                'category' => $cp?->category ? [
                    'name' => $cp->category->name,
                    'slug' => $cp->category->slug,
                ] : null,
                'viewer_state' => [
                    'is_self' => $viewer !== null && $viewer->id === $creator->id,
                    'is_following' => $this->entitlementService->isFollowing($viewer, $creator->id),
                    'is_subscribed' => $this->entitlementService->hasActiveSubscription($viewer, $creator->id),
                ],
            ],
            'plans' => $plans,
            'stories' => $stories,
            'posts' => $posts,
        ]);
    }

    public function showPost(Request $request, string $postPublicId): Response
    {
        $viewer = $request->user();
        $post = Post::query()
            ->with(['creator.creatorProfile', 'mediaAssets', 'category'])
            ->where('public_id', $postPublicId)
            ->firstOrFail();

        if ($this->entitlementService->isBlockedBetween($viewer, $post->creator_user_id) || in_array($post->state, ['removed', 'quarantined'], true)) {
            abort(404, 'Post is unavailable.');
        }

        $previewAsFan = $request->boolean('preview_as_fan', false);
        $serialized = $this->postPublishing->serializeForViewer($post, $viewer, $previewAsFan);

        $comments = [];
        if ($serialized['is_unlocked']) {
            $comments = Comment::query()
                ->with(['author', 'replies.author'])
                ->where('post_id', $post->id)
                ->whereNull('parent_comment_id')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (Comment $c) => [
                    'public_id' => $c->public_id,
                    'state' => $c->state,
                    'body' => $c->state === 'visible' ? $c->body : '[Comment removed]',
                    'edited' => $c->edited_at_utc !== null,
                    'created_at_utc' => $c->created_at?->toIso8601String(),
                    'author' => [
                        'public_id' => $c->author->public_id,
                        'display_name' => $c->author->display_name,
                        'username' => $c->author->username,
                    ],
                    'replies' => $c->replies->map(fn (Comment $r) => [
                        'public_id' => $r->public_id,
                        'state' => $r->state,
                        'body' => $r->state === 'visible' ? $r->body : '[Reply removed]',
                        'created_at_utc' => $r->created_at?->toIso8601String(),
                        'author' => [
                            'public_id' => $r->author->public_id,
                            'display_name' => $r->author->display_name,
                            'username' => $r->author->username,
                        ],
                    ])->values()->all(),
                ])
                ->values()
                ->all();
        }

        return Inertia::render('Public/PostDetail', [
            'post' => $serialized,
            'comments' => $comments,
        ]);
    }

    public function policy(string $slug): Response
    {
        app(NotificationAndSupportService::class)->ensureDefaultCmsPages();

        $cmsPage = CmsPage::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();

        abort_if($cmsPage === null, 404);

        return Inertia::render('Public/PolicyPage', [
            'slug' => $cmsPage->slug,
            'page' => [
                'title' => $cmsPage->title,
                'version' => (string) $cmsPage->version,
                'summary' => $cmsPage->body_markdown,
            ],
        ]);
    }

    public function sitemap(): \Illuminate\Http\Response
    {
        if (! app(PluginRuntimeRegistry::class)->isEnabled('seo-sitemap-pro')) {
            abort(404, 'SEO Sitemap plugin is disabled.');
        }

        $baseUrl = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/');
        $urls = ["{$baseUrl}/", "{$baseUrl}/discover", "{$baseUrl}/terms", "{$baseUrl}/privacy"];

        $creators = User::query()
            ->where('creator_review_state', 'approved')
            ->where('account_state', 'active')
            ->limit(200)
            ->pluck('username');

        foreach ($creators as $username) {
            $urls[] = "{$baseUrl}/c/{$username}";
        }

        $xmlLines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        foreach ($urls as $u) {
            $xmlLines[] = '  <url><loc>'.e($u).'</loc></url>';
        }
        $xmlLines[] = '</urlset>';

        return response(implode("\n", $xmlLines), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function assetLinks(): \Illuminate\Http\JsonResponse
    {
        $packages = \App\Domains\Configuration\Models\MobileClient::query()
            ->where('status', 'active')
            ->whereNotNull('android_package_id')
            ->pluck('android_package_id')
            ->unique()
            ->filter()
            ->values()
            ->all();

        if ($packages === []) {
            $packages = ['com.huipper.creator'];
        }

        $sha256 = (string) config('services.mobile_links.android_sha256', env('ANDROID_APP_LINK_SHA256', 'AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99:AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99'));

        $entries = array_map(fn (string $pkg): array => [
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => $pkg,
                'sha256_cert_fingerprints' => [$sha256],
            ],
        ], $packages);

        return response()->json($entries);
    }

    public function appleAppSiteAssociation(): \Illuminate\Http\JsonResponse
    {
        $bundles = \App\Domains\Configuration\Models\MobileClient::query()
            ->where('status', 'active')
            ->whereNotNull('ios_bundle_id')
            ->pluck('ios_bundle_id')
            ->unique()
            ->filter()
            ->values()
            ->all();

        if ($bundles === []) {
            $bundles = ['com.huipper.creator'];
        }

        $teamId = (string) config('services.mobile_links.apple_team_id', env('APPLE_TEAM_ID', 'TEAMID0000'));
        $details = array_map(fn (string $bundle): array => [
            'appID' => "{$teamId}.{$bundle}",
            'paths' => ['/c/*', '/posts/*', '/discover', '/referrals*'],
        ], $bundles);

        return response()->json([
            'applinks' => [
                'apps' => [],
                'details' => $details,
            ],
        ]);
    }
}
