<?php

use App\Http\Controllers\MediaStreamController;
use App\Http\Controllers\Web\Admin\AdminBrandingController;
use App\Http\Controllers\Web\Admin\AdminCommunicationAndGrowthController;
use App\Http\Controllers\Web\Admin\AdminConsoleController;
use App\Http\Controllers\Web\Admin\AdminContentModerationController;
use App\Http\Controllers\Web\Admin\AdminFinanceController;
use App\Http\Controllers\Web\Admin\AdminMobileAppController;
use App\Http\Controllers\Web\Admin\AdminOperationsController;
use App\Http\Controllers\Web\Admin\AdminPluginAndThemeController;
use App\Http\Controllers\Web\CommerceWebController;
use App\Http\Controllers\Web\CommunicationWebController;
use App\Http\Controllers\Web\PublicPageController;
use App\Http\Controllers\Web\WebAuthController;
use App\Http\Controllers\Web\WorkspaceController;
use Illuminate\Support\Facades\Route;

// Public SEO, Universal/App Links & Trust Surfaces (Inertia SSR enabled)
Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('/sitemap.xml', [PublicPageController::class, 'sitemap'])->name('sitemap');
Route::get('/.well-known/assetlinks.json', [PublicPageController::class, 'assetLinks'])->name('wellknown.assetlinks');
Route::get('/.well-known/apple-app-site-association', [PublicPageController::class, 'appleAppSiteAssociation'])->name('wellknown.aasa');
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
    Route::get('/reset-password/{token}', [WebAuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [WebAuthController::class, 'resetPassword'])->middleware('throttle:6,1')->name('password.update');
});

Route::get('/verify-email/{publicId}/{hash}', [WebAuthController::class, 'verifyWebEmail'])
    ->middleware('throttle:10,1')
    ->name('verification.verify');

// Authenticated Fan & Creator Workspace Routes
Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [WebAuthController::class, 'logout'])->name('logout');

    Route::get('/feed', [WorkspaceController::class, 'feed'])->name('app.feed');
    Route::get('/library', [WorkspaceController::class, 'library'])->name('app.library');
    Route::get('/creator/apply', [WorkspaceController::class, 'showCreatorApplication'])->name('creator.apply');
    Route::post('/creator/apply', [WorkspaceController::class, 'submitCreatorApplication'])->name('creator.apply.submit');
    Route::post('/creator/apply/upload-kyc', [WorkspaceController::class, 'uploadKycDocument'])->name('creator.apply.upload_kyc');

    Route::get('/studio', [WorkspaceController::class, 'studio'])->name('creator.studio');
    Route::get('/studio/audience', [WorkspaceController::class, 'creatorAudience'])->name('creator.audience');
    Route::patch('/studio/profile', [WorkspaceController::class, 'updateCreatorProfile'])->name('creator.studio.profile');
    Route::post('/studio/media', [WorkspaceController::class, 'uploadStudioMedia'])->name('creator.studio.media');
    Route::post('/studio/posts', [WorkspaceController::class, 'storeStudioPost'])->name('creator.studio.posts');
    Route::patch('/studio/posts/{postPublicId}', [WorkspaceController::class, 'updateStudioPost'])->name('creator.studio.posts.update');
    Route::delete('/studio/posts/{postPublicId}', [WorkspaceController::class, 'archiveOrDeleteStudioPost'])->name('creator.studio.posts.archive');
    Route::post('/studio/stories', [WorkspaceController::class, 'storeStudioStory'])->name('creator.studio.stories');

    // Phase 3: Fan Subscriptions, Web Checkout & Creator Earnings/Payouts
    Route::get('/subscriptions', [CommerceWebController::class, 'subscriptions'])->name('app.subscriptions');
    Route::get('/purchases', [CommerceWebController::class, 'purchases'])->name('app.purchases');
    Route::post('/subscriptions/{subscriptionPublicId}/cancel', [CommerceWebController::class, 'cancelSubscription'])->name('app.subscriptions.cancel');
    Route::post('/checkout/start', [CommerceWebController::class, 'sandboxWebCheckout'])
        ->middleware('throttle:20,1')
        ->name('app.checkout.start');
    Route::get('/checkout/return/{orderPublicId}', [CommerceWebController::class, 'checkoutReturn'])->name('app.checkout.return');
    Route::get('/studio/earnings', [CommerceWebController::class, 'creatorEarnings'])->name('creator.earnings');
    Route::get('/studio/earnings/statement.csv', [CommerceWebController::class, 'downloadStatementCsv'])->name('creator.earnings.csv');
    Route::post('/studio/plans', [CommerceWebController::class, 'upsertPlans'])->name('creator.plans.upsert');
    Route::post('/studio/payout-destination', [CommerceWebController::class, 'registerPayoutDestination'])->name('creator.payout.destination');
    Route::post('/studio/payout-onboarding', [CommerceWebController::class, 'startConnectOnboarding'])->name('creator.payout.onboarding');
    Route::post('/studio/payouts', [CommerceWebController::class, 'requestPayout'])->name('creator.payouts.store');

    // Phase 4: Messages, Live, Referrals, Notifications & Support
    Route::get('/messages', [CommunicationWebController::class, 'messages'])->name('app.messages');
    Route::post('/messages/open/{creatorPublicId}', [CommunicationWebController::class, 'openWebConversation'])->name('app.messages.open');
    Route::post('/messages/upload-media', [CommunicationWebController::class, 'uploadWebMessageMedia'])->name('app.messages.upload_media');
    Route::post('/messages/unlock/{messagePublicId}', [CommunicationWebController::class, 'unlockWebLockedMessage'])->name('app.messages.unlock');
    Route::post('/messages/{conversationPublicId}/paid-send', [CommunicationWebController::class, 'paidSendWebMessage'])->name('app.messages.paid_send');
    Route::post('/messages/{conversationPublicId}/typing', [CommunicationWebController::class, 'sendWebTyping'])->name('app.messages.typing');
    Route::post('/messages/{conversationPublicId}/call', [CommunicationWebController::class, 'initiateWebCall'])->name('app.messages.call');
    Route::post('/messages/{conversationPublicId}', [CommunicationWebController::class, 'sendWebMessage'])->name('app.messages.send');
    Route::post('/calls/{callPublicId}/accept', [CommunicationWebController::class, 'acceptWebCall'])->name('app.calls.accept');
    Route::post('/calls/{callPublicId}/decline', [CommunicationWebController::class, 'declineWebCall'])->name('app.calls.decline');
    Route::post('/calls/{callPublicId}/end', [CommunicationWebController::class, 'endWebCall'])->name('app.calls.end');
    Route::post('/calls/{callPublicId}/token', [CommunicationWebController::class, 'renewWebCallToken'])->name('app.calls.token');
    Route::post('/calls/{callPublicId}/video-upgrade/request', [CommunicationWebController::class, 'requestWebVideoUpgrade'])->name('app.calls.video_request');
    Route::post('/calls/{callPublicId}/video-upgrade/respond', [CommunicationWebController::class, 'respondWebVideoUpgrade'])->name('app.calls.video_respond');

    Route::get('/live', [CommunicationWebController::class, 'liveDirectory'])->name('app.live');
    Route::post('/live/start', [CommunicationWebController::class, 'startWebLive'])->name('app.live.start');
    Route::post('/live/{livePublicId}/join', [CommunicationWebController::class, 'joinWebLive'])->name('app.live.join');
    Route::post('/live/{livePublicId}/renew', [CommunicationWebController::class, 'renewWebLiveToken'])->name('app.live.renew');
    Route::post('/live/{livePublicId}/reconnecting', [CommunicationWebController::class, 'markWebLiveReconnecting'])->name('app.live.reconnecting');
    Route::post('/live/{livePublicId}/reconnected', [CommunicationWebController::class, 'markWebLiveReconnected'])->name('app.live.reconnected');
    Route::post('/live/{livePublicId}/kick', [CommunicationWebController::class, 'kickWebLiveParticipant'])->name('app.live.kick');
    Route::post('/live/{livePublicId}/chat-toggle', [CommunicationWebController::class, 'toggleWebLiveChat'])->name('app.live.chat_toggle');
    Route::post('/live/{livePublicId}/chat', [CommunicationWebController::class, 'postWebLiveChat'])->name('app.live.chat');
    Route::post('/live/{livePublicId}/end', [CommunicationWebController::class, 'endWebLive'])->name('app.live.end');
    Route::get('/referrals', [CommunicationWebController::class, 'referrals'])->name('app.referrals');
    Route::post('/referrals/claim', [CommunicationWebController::class, 'claimWebReferralCode'])->name('app.referrals.claim');
    Route::get('/notifications', [CommunicationWebController::class, 'notifications'])->name('app.notifications');
    Route::post('/notifications/read-all', [CommunicationWebController::class, 'markAllWebNotificationsRead'])->name('app.notifications.read_all');
    Route::get('/support-center', [CommunicationWebController::class, 'support'])->name('app.support');
    Route::post('/support-center/tickets', [CommunicationWebController::class, 'createWebSupportTicket'])->name('app.support.tickets.store');
    Route::post('/support-center/tickets/{ticketPublicId}/reply', [CommunicationWebController::class, 'replyWebSupportTicket'])->name('app.support.tickets.reply');
    Route::post('/moderation/appeals', [WorkspaceController::class, 'submitModerationAppeal'])->name('web.moderation.appeals.store');

    // Social & Reporting Actions
    Route::post('/creators/{creatorPublicId}/follow', [WorkspaceController::class, 'follow'])->name('web.follow');
    Route::delete('/creators/{creatorPublicId}/follow', [WorkspaceController::class, 'unfollow'])->name('web.unfollow');
    Route::post('/posts/{postPublicId}/like', [WorkspaceController::class, 'toggleLike'])->name('web.posts.like');
    Route::post('/posts/{postPublicId}/bookmark', [WorkspaceController::class, 'toggleBookmark'])->name('web.posts.bookmark');
    Route::post('/posts/{postPublicId}/comments', [WorkspaceController::class, 'addComment'])->name('web.posts.comments');
    Route::patch('/comments/{commentPublicId}', [WorkspaceController::class, 'updateComment'])->name('web.comments.update');
    Route::delete('/comments/{commentPublicId}', [WorkspaceController::class, 'deleteComment'])->name('web.comments.delete');
    Route::post('/stories/{storyPublicId}/view', [WorkspaceController::class, 'recordStoryView'])->name('web.stories.view');
    Route::post('/stories/{storyPublicId}/reply', [CommunicationWebController::class, 'replyWebStory'])->name('web.stories.reply');
    Route::delete('/stories/{storyPublicId}', [WorkspaceController::class, 'deleteStory'])->name('web.stories.delete');
    Route::post('/reports', [WorkspaceController::class, 'submitReport'])->name('web.reports.store');
    Route::post('/users/{userPublicId}/block', [WorkspaceController::class, 'blockUser'])->name('web.users.block');
    Route::delete('/users/{userPublicId}/block', [WorkspaceController::class, 'unblockUser'])->name('web.users.unblock');
    Route::post('/users/{userPublicId}/mute', [WorkspaceController::class, 'muteUser'])->name('web.users.mute');
    Route::delete('/users/{userPublicId}/mute', [WorkspaceController::class, 'unmuteUser'])->name('web.users.unmute');
    Route::post('/email/verification-notification', [WebAuthController::class, 'resendWebVerification'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('/settings', [WorkspaceController::class, 'settings'])->name('app.settings');
    Route::patch('/settings/preferences', [WorkspaceController::class, 'updatePreferences'])->name('app.settings.preferences');
    Route::patch('/settings/notifications', [WorkspaceController::class, 'updateNotificationPreferences'])->name('app.settings.notifications');
    Route::post('/settings/password', [WorkspaceController::class, 'updatePassword'])
        ->middleware('throttle:10,1')
        ->name('app.settings.password');
    Route::post('/settings/email', [WorkspaceController::class, 'requestEmailChange'])->name('app.settings.email');
    Route::get('/settings/email/confirm/{token}', [WorkspaceController::class, 'confirmEmailChange'])->name('app.settings.email.confirm');
    Route::get('/settings/data-export', [WorkspaceController::class, 'downloadPersonalDataExport'])->name('app.settings.data_export');
    Route::delete('/settings/devices/{devicePublicId}', [WorkspaceController::class, 'revokeDevice'])->name('app.settings.devices.revoke');

    // MFA & Step-Up Authentication
    Route::post('/settings/mfa/begin', [WebAuthController::class, 'beginMfa'])->name('app.mfa.begin');
    Route::post('/settings/mfa/confirm', [WebAuthController::class, 'confirmMfa'])
        ->middleware('throttle:10,1')
        ->name('app.mfa.confirm');
    Route::post('/settings/step-up', [WebAuthController::class, 'verifyStepUp'])
        ->middleware('throttle:10,1')
        ->name('app.step_up');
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
        Route::post('/users/{target:public_id}/support-notes', [AdminConsoleController::class, 'updateUserSupportNotes'])->name('users.support_notes');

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
        Route::post('/moderation/bulk', [AdminContentModerationController::class, 'bulkModerate'])->name('moderation.bulk');
        Route::get('/communications', [AdminCommunicationAndGrowthController::class, 'communications'])->name('communications.index');
        Route::post('/communications/live/{session:public_id}/terminate', [AdminCommunicationAndGrowthController::class, 'terminateLive'])->name('communications.live.terminate');
        Route::post('/communications/conversations/{conversation:public_id}/lock', [AdminCommunicationAndGrowthController::class, 'lockConversation'])->name('communications.conversations.lock');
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
        Route::post('/branding/upload-asset', [AdminBrandingController::class, 'uploadAsset'])->name('branding.upload_asset');
        Route::post('/branding/rollback/{version}', [AdminBrandingController::class, 'rollback'])->name('branding.rollback');
        Route::get('/referrals', [AdminCommunicationAndGrowthController::class, 'referrals'])->name('referrals.index');
        Route::post('/referrals/{program:public_id}/toggle', [AdminCommunicationAndGrowthController::class, 'toggleReferralProgram'])->name('referrals.toggle');
        Route::get('/support-cms', [AdminCommunicationAndGrowthController::class, 'supportAndCms'])->name('support_cms.index');
        Route::post('/support-cms/tickets/{ticket:public_id}', [AdminCommunicationAndGrowthController::class, 'updateTicket'])->name('support_cms.tickets.update');
        Route::post('/support-cms/cms', [AdminCommunicationAndGrowthController::class, 'publishCmsPage'])->name('support_cms.cms.publish');
        Route::post('/support-cms/email-templates/{templateKey}', [AdminCommunicationAndGrowthController::class, 'updateEmailTemplate'])->name('support_cms.email.update');
        Route::post('/support-cms/email-templates/{templateKey}/test', [AdminCommunicationAndGrowthController::class, 'sendTestEmailTemplate'])->name('support_cms.email.test');

        // Plugin Manager & Theme Manager
        Route::get('/plugins', [AdminPluginAndThemeController::class, 'plugins'])->name('plugins.index');
        Route::post('/plugins', [AdminPluginAndThemeController::class, 'installPlugin'])->name('plugins.install');
        Route::post('/plugins/{plugin:public_id}/toggle', [AdminPluginAndThemeController::class, 'togglePlugin'])->name('plugins.toggle');
        Route::post('/plugins/{plugin:public_id}/settings', [AdminPluginAndThemeController::class, 'updatePluginSettings'])->name('plugins.settings');
        Route::delete('/plugins/{plugin:public_id}', [AdminPluginAndThemeController::class, 'uninstallPlugin'])->name('plugins.uninstall');

        Route::get('/themes', [AdminPluginAndThemeController::class, 'themes'])->name('themes.index');
        Route::post('/themes', [AdminPluginAndThemeController::class, 'createTheme'])->name('themes.create');
        Route::post('/themes/{theme:public_id}/activate', [AdminPluginAndThemeController::class, 'activateTheme'])->name('themes.activate');
        Route::delete('/themes/{theme:public_id}', [AdminPluginAndThemeController::class, 'deleteTheme'])->name('themes.delete');
    });

    // Top-level Dedicated Mobile App Admin Module (requires 'integrations' capability — PRD Section 24)
    Route::middleware('staff:integrations')->group(function (): void {
        Route::get('/mobile-app', [AdminMobileAppController::class, 'index'])->name('mobile.index');
        Route::post('/mobile-app/generate', [AdminMobileAppController::class, 'generate'])->name('mobile.generate');
        Route::post('/mobile-app/{client:public_id}/rotate', [AdminMobileAppController::class, 'rotate'])->name('mobile.rotate');
        Route::post('/mobile-app/{client:public_id}/revoke', [AdminMobileAppController::class, 'revoke'])->name('mobile.revoke');
        Route::patch('/mobile-app/{client:public_id}/policy', [AdminMobileAppController::class, 'updatePolicy'])->name('mobile.policy');
        Route::get('/mobile-app/{client:public_id}/handoff.json', [AdminMobileAppController::class, 'downloadHandoff'])->name('mobile.handoff');

        // Phase 5: Encrypted Integration Secrets & Diagnostics
        Route::get('/integrations', [AdminOperationsController::class, 'integrations'])->name('integrations.index');
        Route::post('/integrations/{providerKey}', [AdminOperationsController::class, 'updateIntegration'])->name('integrations.update');
        Route::post('/integrations/{providerKey}/test', [AdminOperationsController::class, 'testIntegration'])->name('integrations.test');
    });

    // Phase 5: Executive Analytics, Permissioned Formula-Safe CSV Exports (INT-12) & Reconciliation Drills (INT-13)
    Route::get('/analytics', [AdminOperationsController::class, 'analytics'])->name('analytics.index');
    Route::post('/analytics/exports', [AdminOperationsController::class, 'generateExport'])->name('analytics.exports.store');
    Route::get('/analytics/exports/{exportJob:public_id}', [AdminOperationsController::class, 'downloadExport'])->name('analytics.exports.download');
    Route::post('/analytics/drills', [AdminOperationsController::class, 'runDrill'])->name('analytics.drills.run');
    Route::middleware('staff:settings')->group(function (): void {
        Route::get('/system', [AdminOperationsController::class, 'system'])->name('system.index');
        Route::post('/system/retention-cleanup', [AdminOperationsController::class, 'runRetentionCleanup'])->name('system.retention');
    });

    // Staff Permissions & Audit Read
    Route::get('/staff-security', [AdminConsoleController::class, 'staffSecurity'])->name('staff.index');
    Route::post('/staff-security/promote', [AdminConsoleController::class, 'promoteStaffAdmin'])->name('staff.promote');
    Route::post('/staff-security/{target:public_id}/permissions', [AdminConsoleController::class, 'syncStaffPermissions'])->name('staff.permissions');

    Route::middleware('staff:audit_read')->group(function (): void {
        Route::get('/audit-logs', [AdminConsoleController::class, 'auditLogs'])->name('audit.index');
    });

    // Commerce, Gateways, Refunds & Creator Payouts (strictly requires 'finance' capability — PRD ROLE-03 & Section 23)
    Route::middleware('staff:finance')->group(function (): void {
        Route::get('/commerce', [AdminFinanceController::class, 'commerce'])->name('commerce.index');
        Route::post('/commerce/gateways/{gateway:public_id}/toggle', [AdminFinanceController::class, 'toggleGateway'])->name('commerce.gateways.toggle');
        Route::post('/commerce/catalog/{mapping:public_id}/sync', [AdminFinanceController::class, 'syncCatalogMapping'])->name('commerce.catalog.sync');
        Route::post('/commerce/orders/{order:public_id}/refund', [AdminFinanceController::class, 'refundOrder'])->name('commerce.orders.refund');
        Route::post('/commerce/orders/{order:public_id}/dispute', [AdminFinanceController::class, 'openOrderDispute'])->name('commerce.orders.dispute');
        Route::post('/commerce/disputes/{dispute:public_id}/resolve', [AdminFinanceController::class, 'resolveDispute'])->name('commerce.disputes.resolve');
        Route::get('/payouts', [AdminFinanceController::class, 'payouts'])->name('payouts.index');
        Route::post('/payouts/{payout:public_id}/transition', [AdminFinanceController::class, 'transitionPayout'])->name('payouts.transition');
        Route::post('/payouts/{payout:public_id}/retry', [AdminFinanceController::class, 'retryPayout'])->name('payouts.retry');
        Route::post('/payouts/manual-adjustment', [AdminFinanceController::class, 'manualLedgerAdjustment'])->name('payouts.manual_adjustment');
    });
});
