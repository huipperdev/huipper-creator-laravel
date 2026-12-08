<?php

use App\Http\Controllers\MediaStreamController;
use App\Http\Controllers\Web\Admin\AdminBrandingController;
use App\Http\Controllers\Web\Admin\AdminConsoleController;
use App\Http\Controllers\Web\Admin\AdminContentModerationController;
use App\Http\Controllers\Web\Admin\AdminMobileAppController;
use App\Http\Controllers\Web\PublicPageController;
use App\Http\Controllers\Web\WebAuthController;
use App\Http\Controllers\Web\WorkspaceController;
use Illuminate\Support\Facades\Route;

// Public SEO & Trust Surfaces (Inertia SSR enabled)
Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('/discover', [PublicPageController::class, 'discover'])->name('discover');
Route::get('/c/{username}', [PublicPageController::class, 'creatorProfile'])->name('creator.profile');
Route::get('/posts/{postPublicId}', [PublicPageController::class, 'showPost'])->name('posts.show');
Route::get('/media/{mediaPublicId}/stream', [MediaStreamController::class, 'stream'])->name('media.stream');

Route::get('/{slug}', [PublicPageController::class, 'policy'])
    ->whereIn('slug', ['terms', 'privacy', 'community-rules', 'support', 'account-deletion'])
    ->name('policy.show');

// Guest Authentication Routes
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [WebAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [WebAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register', [WebAuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [WebAuthController::class, 'register'])->middleware('throttle:10,1');
    Route::get('/forgot-password', [WebAuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [WebAuthController::class, 'sendResetLink'])->middleware('throttle:6,1');
});

// Authenticated Fan & Creator Workspace Routes
Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [WebAuthController::class, 'logout'])->name('logout');

    Route::get('/feed', [WorkspaceController::class, 'feed'])->name('app.feed');
    Route::get('/library', [WorkspaceController::class, 'library'])->name('app.library');
    Route::get('/creator/apply', [WorkspaceController::class, 'showCreatorApplication'])->name('creator.apply');
    Route::post('/creator/apply', [WorkspaceController::class, 'submitCreatorApplication'])->name('creator.apply.submit');

    Route::get('/studio', [WorkspaceController::class, 'studio'])->name('creator.studio');
    Route::patch('/studio/profile', [WorkspaceController::class, 'updateCreatorProfile'])->name('creator.studio.profile');
    Route::post('/studio/media', [WorkspaceController::class, 'uploadStudioMedia'])->name('creator.studio.media');
    Route::post('/studio/posts', [WorkspaceController::class, 'storeStudioPost'])->name('creator.studio.posts');
    Route::post('/studio/stories', [WorkspaceController::class, 'storeStudioStory'])->name('creator.studio.stories');

    // Social & Reporting Actions
    Route::post('/creators/{creatorPublicId}/follow', [WorkspaceController::class, 'follow'])->name('web.follow');
    Route::delete('/creators/{creatorPublicId}/follow', [WorkspaceController::class, 'unfollow'])->name('web.unfollow');
    Route::post('/posts/{postPublicId}/like', [WorkspaceController::class, 'toggleLike'])->name('web.posts.like');
    Route::post('/posts/{postPublicId}/bookmark', [WorkspaceController::class, 'toggleBookmark'])->name('web.posts.bookmark');
    Route::post('/posts/{postPublicId}/comments', [WorkspaceController::class, 'addComment'])->name('web.posts.comments');
    Route::delete('/comments/{commentPublicId}', [WorkspaceController::class, 'deleteComment'])->name('web.comments.delete');
    Route::post('/reports', [WorkspaceController::class, 'submitReport'])->name('web.reports.store');
    Route::post('/users/{userPublicId}/block', [WorkspaceController::class, 'blockUser'])->name('web.users.block');

    Route::get('/settings', [WorkspaceController::class, 'settings'])->name('app.settings');
    Route::patch('/settings/preferences', [WorkspaceController::class, 'updatePreferences'])->name('app.settings.preferences');
    Route::delete('/settings/devices/{devicePublicId}', [WorkspaceController::class, 'revokeDevice'])->name('app.settings.devices.revoke');

    // MFA & Step-Up Authentication
    Route::post('/settings/mfa/begin', [WebAuthController::class, 'beginMfa'])->name('app.mfa.begin');
    Route::post('/settings/mfa/confirm', [WebAuthController::class, 'confirmMfa'])->name('app.mfa.confirm');
    Route::post('/settings/step-up', [WebAuthController::class, 'verifyStepUp'])->name('app.step_up');
    Route::post('/settings/account-deletion', [WebAuthController::class, 'requestDeletion'])->name('app.deletion');
});

// Isolated Web Admin Panel (Deny-by-default staff capabilities per PRD Section 02, 22, 23, 24)
Route::middleware(['auth', 'staff'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', [AdminConsoleController::class, 'dashboard'])->name('dashboard');

    // People & User Governance (requires 'users' capability)
    Route::middleware('staff:users')->group(function (): void {
        Route::get('/users', [AdminConsoleController::class, 'users'])->name('users.index');
        Route::post('/users/{target:public_id}/restrict', [AdminConsoleController::class, 'restrictUser'])->name('users.restrict');
        Route::post('/users/{target:public_id}/suspend', [AdminConsoleController::class, 'suspendUser'])->name('users.suspend');
        Route::post('/users/{target:public_id}/reactivate', [AdminConsoleController::class, 'reactivateUser'])->name('users.reactivate');

        Route::get('/creators', [AdminContentModerationController::class, 'creators'])->name('creators.index');
        Route::post('/creators/applications/{application:public_id}/review', [AdminContentModerationController::class, 'reviewCreatorApplication'])->name('creators.review');
        Route::post('/creators/{creator:public_id}/verification-badge', [AdminContentModerationController::class, 'toggleVerificationBadge'])->name('creators.badge');
    });

    // Content & Moderation Queues (requires 'moderation' capability)
    Route::middleware('staff:moderation')->group(function (): void {
        Route::get('/posts', [AdminContentModerationController::class, 'posts'])->name('posts.index');
        Route::post('/posts/{post:public_id}/moderate', [AdminContentModerationController::class, 'moderatePost'])->name('posts.moderate');
        Route::get('/stories', [AdminContentModerationController::class, 'stories'])->name('stories.index');
        Route::post('/stories/{story:public_id}/moderate', [AdminContentModerationController::class, 'moderateStory'])->name('stories.moderate');
        Route::get('/moderation', [AdminContentModerationController::class, 'moderationQueue'])->name('moderation.index');
        Route::post('/moderation/reports/{report:public_id}/resolve', [AdminContentModerationController::class, 'resolveReport'])->name('moderation.reports.resolve');
        Route::post('/moderation/appeals/{appeal:public_id}/resolve', [AdminContentModerationController::class, 'resolveAppeal'])->name('moderation.appeals.resolve');
    });

    // Dynamic Branding, Categories & General Settings (requires 'settings' capability)
    Route::middleware('staff:settings')->group(function (): void {
        Route::get('/categories', [AdminContentModerationController::class, 'categories'])->name('categories.index');
        Route::post('/categories', [AdminContentModerationController::class, 'storeCategory'])->name('categories.store');
        Route::post('/categories/{category:public_id}/toggle', [AdminContentModerationController::class, 'toggleCategory'])->name('categories.toggle');

        Route::get('/branding', [AdminBrandingController::class, 'index'])->name('branding.index');
        Route::post('/branding/preview', [AdminBrandingController::class, 'preview'])->name('branding.preview');
        Route::post('/branding/draft', [AdminBrandingController::class, 'saveDraft'])->name('branding.draft');
        Route::post('/branding/publish', [AdminBrandingController::class, 'publish'])->name('branding.publish');
        Route::post('/branding/rollback/{version}', [AdminBrandingController::class, 'rollback'])->name('branding.rollback');
    });

    // Top-level Dedicated Mobile App Admin Module (requires 'integrations' capability — PRD Section 24)
    Route::middleware('staff:integrations')->group(function (): void {
        Route::get('/mobile-app', [AdminMobileAppController::class, 'index'])->name('mobile.index');
        Route::post('/mobile-app/generate', [AdminMobileAppController::class, 'generate'])->name('mobile.generate');
        Route::post('/mobile-app/{client:public_id}/rotate', [AdminMobileAppController::class, 'rotate'])->name('mobile.rotate');
        Route::post('/mobile-app/{client:public_id}/revoke', [AdminMobileAppController::class, 'revoke'])->name('mobile.revoke');
        Route::patch('/mobile-app/{client:public_id}/policy', [AdminMobileAppController::class, 'updatePolicy'])->name('mobile.policy');
        Route::get('/mobile-app/{client:public_id}/handoff.json', [AdminMobileAppController::class, 'downloadHandoff'])->name('mobile.handoff');
    });

    // Staff Permissions & Audit Read
    Route::get('/staff-security', [AdminConsoleController::class, 'staffSecurity'])->name('staff.index');
    Route::post('/staff-security/{target:public_id}/permissions', [AdminConsoleController::class, 'syncStaffPermissions'])->name('staff.permissions');

    Route::middleware('staff:audit_read')->group(function (): void {
        Route::get('/audit-logs', [AdminConsoleController::class, 'auditLogs'])->name('audit.index');
    });
});
