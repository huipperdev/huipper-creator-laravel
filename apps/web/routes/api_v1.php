<?php

use App\Http\Controllers\Api\V1\BootstrapController;
use App\Http\Controllers\Api\V1\ContentApiController;
use App\Http\Controllers\Api\V1\CreatorSocialApiController;
use App\Http\Controllers\Api\V1\MobileAuthController;
use Illuminate\Support\Facades\Route;

// All /api/v1 endpoints require a valid, non-revoked public X-Mobile-Client-Key
Route::middleware(['mobile.client'])->group(function (): void {
    // Public runtime bootstrap & dynamic branding tokens (supports ETag / 304)
    Route::get('/bootstrap', [BootstrapController::class, 'show'])->name('bootstrap');

    // Public Discovery & Safe Preview Endpoints (optional Sanctum viewer resolution)
    Route::get('/categories', [CreatorSocialApiController::class, 'categories'])->name('categories');
    Route::get('/creators', [CreatorSocialApiController::class, 'creators'])->name('creators.index');
    Route::get('/creators/{usernameOrPublicId}', [CreatorSocialApiController::class, 'showCreator'])->name('creators.show');
    Route::get('/posts/{postPublicId}', [ContentApiController::class, 'showPost'])->name('posts.show');
    Route::get('/stories/{storyPublicId}', [ContentApiController::class, 'showStory'])->name('stories.show');
    Route::get('/media/{mediaPublicId}/playback', [ContentApiController::class, 'mediaPlayback'])->name('media.playback');

    // Rate-limited authentication & account recovery endpoints
    Route::middleware(['throttle:15,1'])->group(function (): void {
        Route::post('/auth/register', [MobileAuthController::class, 'register'])->name('auth.register');
        Route::post('/auth/login', [MobileAuthController::class, 'login'])->name('auth.login');
        Route::post('/auth/forgot-password', [MobileAuthController::class, 'forgotPassword'])->name('auth.forgot');
    });

    // Authenticated fan & creator operations (Sanctum per-device revocable tokens)
    Route::middleware(['auth:sanctum'])->group(function (): void {
        Route::get('/me', [MobileAuthController::class, 'me'])->name('me');
        Route::post('/auth/logout', [MobileAuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/email/resend', [MobileAuthController::class, 'resendVerification'])
            ->middleware('throttle:6,1')
            ->name('auth.email.resend');

        Route::get('/devices', [MobileAuthController::class, 'devices'])->name('devices.index');
        Route::delete('/devices/{devicePublicId}', [MobileAuthController::class, 'revokeDevice'])->name('devices.revoke');

        Route::post('/account/deletion-request', [MobileAuthController::class, 'requestDeletion'])
            ->middleware('idempotent:account_deletion')
            ->name('account.deletion');

        // Phase 2: Creator onboarding & profile
        Route::post('/creators/apply', [CreatorSocialApiController::class, 'applyForCreator'])->name('creators.apply');
        Route::patch('/creator/profile', [CreatorSocialApiController::class, 'updateCreatorProfile'])->name('creator.profile.update');

        // Phase 2: Feed, Bookmarks, Follows, Blocks, Mutes, Reports
        Route::get('/feed', [CreatorSocialApiController::class, 'feed'])->name('feed');
        Route::get('/bookmarks', [CreatorSocialApiController::class, 'bookmarks'])->name('bookmarks');
        Route::post('/creators/{creatorPublicId}/follow', [CreatorSocialApiController::class, 'follow'])->name('creators.follow');
        Route::delete('/creators/{creatorPublicId}/follow', [CreatorSocialApiController::class, 'unfollow'])->name('creators.unfollow');
        Route::post('/users/{userPublicId}/block', [CreatorSocialApiController::class, 'block'])->name('users.block');
        Route::delete('/users/{userPublicId}/block', [CreatorSocialApiController::class, 'unblock'])->name('users.unblock');
        Route::post('/users/{userPublicId}/mute', [CreatorSocialApiController::class, 'mute'])->name('users.mute');
        Route::delete('/users/{userPublicId}/mute', [CreatorSocialApiController::class, 'unmute'])->name('users.unmute');
        Route::post('/reports', [CreatorSocialApiController::class, 'report'])->name('reports.store');

        // Phase 2: Uploads, Posts, Social Reactions/Comments, Stories
        Route::post('/uploads', [ContentApiController::class, 'initiateUpload'])->name('uploads.initiate');
        Route::put('/uploads/{uploadPublicId}/chunk', [ContentApiController::class, 'uploadChunk'])->name('uploads.chunk');
        Route::post('/uploads/{uploadPublicId}/complete', [ContentApiController::class, 'completeUpload'])->name('uploads.complete');

        Route::post('/posts', [ContentApiController::class, 'storePost'])->name('posts.store');
        Route::patch('/posts/{postPublicId}', [ContentApiController::class, 'updatePost'])->name('posts.update');
        Route::delete('/posts/{postPublicId}', [ContentApiController::class, 'archiveOrDeletePost'])->name('posts.destroy');
        Route::post('/posts/{postPublicId}/like', [ContentApiController::class, 'likePost'])->name('posts.like');
        Route::delete('/posts/{postPublicId}/like', [ContentApiController::class, 'unlikePost'])->name('posts.unlike');
        Route::post('/posts/{postPublicId}/bookmark', [ContentApiController::class, 'bookmarkPost'])->name('posts.bookmark');
        Route::delete('/posts/{postPublicId}/bookmark', [ContentApiController::class, 'unbookmarkPost'])->name('posts.unbookmark');
        Route::post('/posts/{postPublicId}/comments', [ContentApiController::class, 'addComment'])->name('posts.comments.store');
        Route::patch('/comments/{commentPublicId}', [ContentApiController::class, 'editComment'])->name('comments.update');
        Route::delete('/comments/{commentPublicId}', [ContentApiController::class, 'deleteComment'])->name('comments.destroy');

        Route::post('/stories', [ContentApiController::class, 'publishStory'])->name('stories.store');
        Route::post('/stories/{storyPublicId}/view', [ContentApiController::class, 'recordStoryView'])->name('stories.view');
        Route::delete('/stories/{storyPublicId}', [ContentApiController::class, 'deleteStory'])->name('stories.destroy');
        Route::get('/creator/stories/archive', [ContentApiController::class, 'creatorStoryArchive'])->name('creator.stories.archive');
    });
});
