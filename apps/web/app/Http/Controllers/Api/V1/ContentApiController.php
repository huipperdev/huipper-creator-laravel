<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Content\Models\UploadSession;
use App\Domains\Content\Services\MediaPipelineService;
use App\Domains\Content\Services\PostPublishingService;
use App\Domains\Content\Services\StoryPublishingService;
use App\Domains\Social\Models\Comment;
use App\Domains\Social\Services\SocialGraphService;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class ContentApiController extends Controller
{
    public function __construct(
        private readonly MediaPipelineService $mediaPipeline,
        private readonly PostPublishingService $postPublishing,
        private readonly StoryPublishingService $storyPublishing,
        private readonly SocialGraphService $socialGraph,
        private readonly ContentEntitlementService $entitlementService,
    ) {}

    public function initiateUpload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'purpose' => ['required', 'string', 'in:post_image,post_video,story_photo,story_video,avatar,cover,verification_doc,message_media'],
            'original_filename' => ['required', 'string', 'max:255'],
            'declared_mime' => ['required', 'string', 'max:100'],
            'byte_size' => ['required', 'integer', 'min:1'],
            'sha256_checksum' => ['nullable', 'string', 'size:64'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $session = $this->mediaPipeline->initiateSession($actor, $validated);

        return ApiResponse::success([
            'upload_public_id' => $session->public_id,
            'state' => $session->state,
            'chunk_endpoint' => url("/api/v1/uploads/{$session->public_id}/chunk"),
            'complete_endpoint' => url("/api/v1/uploads/{$session->public_id}/complete"),
            'expires_at_utc' => $session->expires_at_utc->toIso8601String(),
        ], 201);
    }

    public function uploadChunk(Request $request, string $uploadPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $session = UploadSession::query()->where('public_id', $uploadPublicId)->firstOrFail();

        $binary = $request->hasFile('chunk')
            ? (string) file_get_contents($request->file('chunk')->getRealPath())
            : ($request->filled('chunk_base64')
                ? (string) base64_decode((string) $request->input('chunk_base64'), true)
                : (string) $request->getContent());

        $updated = $this->mediaPipeline->writeChunk($actor, $session, $binary);

        return ApiResponse::success([
            'upload_public_id' => $updated->public_id,
            'received_byte_size' => $updated->received_byte_size,
            'expected_byte_size' => $updated->expected_byte_size,
            'state' => $updated->state,
        ]);
    }

    public function completeUpload(Request $request, string $uploadPublicId): JsonResponse
    {
        $validated = $request->validate([
            'alt_text' => ['nullable', 'string', 'max:300'],
            'duration_seconds' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $session = UploadSession::query()->where('public_id', $uploadPublicId)->firstOrFail();
        $asset = $this->mediaPipeline->finalizeSession(
            actor: $actor,
            session: $session,
            altText: $validated['alt_text'] ?? null,
            durationSeconds: isset($validated['duration_seconds']) ? (int) $validated['duration_seconds'] : null,
        );

        return ApiResponse::success([
            'media_public_id' => $asset->public_id,
            'media_kind' => $asset->media_kind,
            'detected_mime' => $asset->detected_mime,
            'processing_state' => $asset->processing_state,
            'moderation_state' => $asset->moderation_state,
            'exif_stripped' => $asset->exif_stripped,
        ]);
    }

    public function mediaPlayback(Request $request, string $mediaPublicId): JsonResponse
    {
        $validated = $request->validate([
            'context_type' => ['required', 'string', 'in:post,story,profile'],
            'context_public_id' => ['required', 'string'],
        ]);

        /** @var User|null $viewer */
        $viewer = $this->resolveOptionalViewer($request);
        $asset = MediaAsset::query()->where('public_id', $mediaPublicId)->firstOrFail();

        $signed = $this->mediaPipeline->issueSignedPlaybackUrl(
            asset: $asset,
            viewer: $viewer,
            contextType: $validated['context_type'],
            contextPublicId: $validated['context_public_id'],
        );

        return ApiResponse::success($signed);
    }

    public function storePost(Request $request): JsonResponse
    {
        $validated = $this->validatePostPayload($request);

        /** @var User $creator */
        $creator = $request->user();
        $post = $this->postPublishing->savePost($creator, $validated);

        return ApiResponse::success($this->postPublishing->serializeForViewer($post, $creator), 201);
    }

    public function updatePost(Request $request, string $postPublicId): JsonResponse
    {
        $validated = $this->validatePostPayload($request);

        /** @var User $creator */
        $creator = $request->user();
        $existing = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $post = $this->postPublishing->savePost($creator, $validated, $existing);

        return ApiResponse::success($this->postPublishing->serializeForViewer($post, $creator));
    }

    public function showPost(Request $request, string $postPublicId): JsonResponse
    {
        $viewer = $this->resolveOptionalViewer($request);
        $post = Post::query()->with(['creator.creatorProfile', 'mediaAssets', 'category'])->where('public_id', $postPublicId)->firstOrFail();

        if ($this->entitlementService->isBlockedBetween($viewer, $post->creator_user_id)) {
            return ApiResponse::error('UNAVAILABLE', 'Post is unavailable.', 404);
        }

        if (in_array($post->state, ['removed', 'quarantined'], true)) {
            return ApiResponse::error('UNAVAILABLE', 'Post is unavailable.', 404);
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
                ->map(fn (Comment $c) => $this->serializeComment($c))
                ->values()
                ->all();
        }

        return ApiResponse::success([
            'post' => $serialized,
            'comments' => $comments,
        ]);
    }

    public function archiveOrDeletePost(Request $request, string $postPublicId): JsonResponse
    {
        /** @var User $creator */
        $creator = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $action = $request->input('action', 'archive');
        $updated = $this->postPublishing->archiveOrDeleteRequest($creator, $post, (string) $action, $request->input('reason'));

        return ApiResponse::success([
            'post_public_id' => $updated->public_id,
            'state' => $updated->state,
        ]);
    }

    public function likePost(Request $request, string $postPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $this->socialGraph->setPostLike($actor, $post, true);

        return ApiResponse::success(['liked' => true, 'likes_count' => $post->fresh()?->likes_count]);
    }

    public function unlikePost(Request $request, string $postPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $this->socialGraph->setPostLike($actor, $post, false);

        return ApiResponse::success(['liked' => false, 'likes_count' => $post->fresh()?->likes_count]);
    }

    public function bookmarkPost(Request $request, string $postPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $this->socialGraph->setPostBookmark($actor, $post, true);

        return ApiResponse::success(['bookmarked' => true]);
    }

    public function unbookmarkPost(Request $request, string $postPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $this->socialGraph->setPostBookmark($actor, $post, false);

        return ApiResponse::success(['bookmarked' => false]);
    }

    public function addComment(Request $request, string $postPublicId): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:1000'],
            'parent_public_id' => ['nullable', 'string'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $post = Post::query()->where('public_id', $postPublicId)->firstOrFail();
        $comment = $this->socialGraph->addComment(
            actor: $actor,
            post: $post,
            body: $validated['body'],
            parentPublicId: $validated['parent_public_id'] ?? null,
        );

        return ApiResponse::success($this->serializeComment($comment), 201);
    }

    public function editComment(Request $request, string $commentPublicId): JsonResponse
    {
        $validated = $request->validate(['body' => ['required', 'string', 'min:1', 'max:1000']]);
        /** @var User $actor */
        $actor = $request->user();
        $comment = Comment::query()->where('public_id', $commentPublicId)->firstOrFail();
        $updated = $this->socialGraph->editComment($actor, $comment, $validated['body']);

        return ApiResponse::success($this->serializeComment($updated->load('author')));
    }

    public function deleteComment(Request $request, string $commentPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $comment = Comment::query()->where('public_id', $commentPublicId)->firstOrFail();
        $this->socialGraph->removeComment($actor, $comment, $request->input('reason'));

        return ApiResponse::success(['removed' => true]);
    }

    public function publishStory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'media_public_id' => ['required', 'string'],
            'caption' => ['nullable', 'string', 'max:280'],
            'access_mode' => ['required', 'string', 'in:public_free,followers_free,subscribers'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $story = $this->storyPublishing->publishStory($creator, $validated);

        return ApiResponse::success($this->storyPublishing->serializeForViewer($story, $creator), 201);
    }

    public function showStory(Request $request, string $storyPublicId): JsonResponse
    {
        $viewer = $this->resolveOptionalViewer($request);
        $story = Story::query()->with(['creator.creatorProfile', 'mediaAsset'])->where('public_id', $storyPublicId)->firstOrFail();

        $decision = $this->entitlementService->evaluateStoryAccess($story, $viewer);
        // PRD Section 11 Acceptance: An expired or removed story cannot be retrieved through its original API ID
        if (in_array($decision['reason'], ['STORY_EXPIRED', 'STORY_REMOVED', 'BLOCKED', 'CREATOR_UNAVAILABLE'], true)) {
            return ApiResponse::error(
                code: $decision['reason'] === 'STORY_EXPIRED' ? 'STORY_EXPIRED' : 'UNAVAILABLE',
                message: $decision['reason'] === 'STORY_EXPIRED' ? 'Story expired.' : 'Story is unavailable.',
                status: 410,
                retryable: false,
            );
        }

        return ApiResponse::success($this->storyPublishing->serializeForViewer($story, $viewer));
    }

    public function recordStoryView(Request $request, string $storyPublicId): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $story = Story::query()->where('public_id', $storyPublicId)->firstOrFail();

        if (! $story->isActiveNow()) {
            return ApiResponse::error('STORY_EXPIRED', 'Story expired.', 410);
        }

        $this->storyPublishing->recordUniqueView($story, $viewer);

        return ApiResponse::success(['recorded' => true]);
    }

    public function deleteStory(Request $request, string $storyPublicId): JsonResponse
    {
        /** @var User $creator */
        $creator = $request->user();
        $story = Story::query()->where('public_id', $storyPublicId)->firstOrFail();
        $this->storyPublishing->deleteStory($creator, $story);

        return ApiResponse::success(['deleted' => true]);
    }

    public function creatorStoryArchive(Request $request): JsonResponse
    {
        /** @var User $creator */
        $creator = $request->user();
        abort_unless($creator->isApprovedCreator(), 403);

        $archived = Story::query()
            ->with('mediaAsset')
            ->where('creator_user_id', $creator->id)
            ->whereNotIn('state', ['deleted', 'removed'])
            ->whereNotNull('archive_until_utc')
            ->where('archive_until_utc', '>', now()->utc())
            ->orderByDesc('published_at_utc')
            ->limit(50)
            ->get()
            ->map(fn (Story $s) => [
                'public_id' => $s->public_id,
                'caption' => $s->caption,
                'access_mode' => $s->access_mode,
                'views_count' => $s->views_count,
                'is_active_publicly' => $s->isActiveNow(),
                'published_at_utc' => $s->published_at_utc?->toIso8601String(),
                'expires_at_utc' => $s->expires_at_utc?->toIso8601String(),
                'archive_until_utc' => $s->archive_until_utc?->toIso8601String(),
            ]);

        return ApiResponse::success($archived);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePostPayload(Request $request): array
    {
        return $request->validate([
            'caption' => ['nullable', 'string', 'max:5000'],
            'teaser_text' => ['nullable', 'string', 'max:220'],
            'category_public_id' => ['nullable', 'string'],
            'tags' => ['nullable', 'array', 'max:10'],
            'access_mode' => ['required', 'string', 'in:public_free,followers_free,subscribers,ppv'],
            'ppv_price_minor' => ['nullable', 'integer', 'min:100', 'max:100000'],
            'ppv_currency' => ['nullable', 'string', 'size:3'],
            'comments_enabled' => ['sometimes', 'boolean'],
            'media_public_ids' => ['nullable', 'array', 'max:10'],
            'publish_action' => ['required', 'string', 'in:draft,schedule,publish'],
            'scheduled_for_utc' => ['nullable', 'date'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeComment(Comment $c): array
    {
        $visible = $c->state === 'visible';

        return [
            'public_id' => $c->public_id,
            'state' => $c->state,
            'body' => $visible ? $c->body : '[Comment removed]',
            'edited' => $c->edited_at_utc !== null,
            'created_at_utc' => $c->created_at?->toIso8601String(),
            'author' => [
                'public_id' => $c->author->public_id,
                'display_name' => $c->author->display_name,
                'username' => $c->author->username,
            ],
            'replies' => $c->relationLoaded('replies')
                ? $c->replies->map(fn (Comment $r) => [
                    'public_id' => $r->public_id,
                    'state' => $r->state,
                    'body' => $r->state === 'visible' ? $r->body : '[Reply removed]',
                    'edited' => $r->edited_at_utc !== null,
                    'created_at_utc' => $r->created_at?->toIso8601String(),
                    'author' => [
                        'public_id' => $r->author->public_id,
                        'display_name' => $r->author->display_name,
                        'username' => $r->author->username,
                    ],
                ])->values()->all()
                : [],
        ];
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
