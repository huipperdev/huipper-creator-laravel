<?php

use App\Http\Controllers\Api\V1\BootstrapController;
use App\Http\Controllers\Api\V1\CommerceApiController;
use App\Http\Controllers\Api\V1\CommunicationAndGrowthApiController;
use App\Http\Controllers\Api\V1\ContentApiController;
use App\Http\Controllers\Api\V1\CreatorSocialApiController;
use App\Http\Controllers\Api\V1\MobileAuthController;
use Illuminate\Support\Facades\Route;

// Signed Payment Provider Webhooks (remain active even when gateway disabled for new checkouts — INT-11)
Route::post('/webhooks/{provider}', [CommerceApiController::class, 'webhook'])->name('webhooks.provider');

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
    Route::get('/cms/{slug}', [CommunicationAndGrowthApiController::class, 'cmsPage'])->name('cms.show');
    Route::get('/live', [CommunicationAndGrowthApiController::class, 'activeLiveSessions'])->name('live.index');

    // Rate-limited authentication & account recovery endpoints
    Route::middleware(['throttle:15,1'])->group(function (): void {
        Route::post('/auth/register', [MobileAuthController::class, 'register'])->name('auth.register');
        Route::post('/auth/login', [MobileAuthController::class, 'login'])->name('auth.login');
        Route::post('/auth/forgot-password', [MobileAuthController::class, 'forgotPassword'])->name('auth.forgot');
        Route::post('/auth/reset-password', [MobileAuthController::class, 'resetPassword'])->name('auth.reset');
    });

    // Authenticated fan & creator operations (Sanctum per-device revocable tokens)
    Route::middleware(['auth:sanctum'])->group(function (): void {
        Route::post('/broadcasting/auth', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Support\Facades\Broadcast::auth($request);
        })->name('broadcasting.auth');

        Route::get('/me', [MobileAuthController::class, 'me'])->name('me');
        Route::post('/auth/logout', [MobileAuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/email/resend', [MobileAuthController::class, 'resendVerification'])
            ->middleware('throttle:6,1')
            ->name('auth.email.resend');

        Route::get('/devices', [MobileAuthController::class, 'devices'])->name('devices.index');
        Route::post('/devices/push-token', [MobileAuthController::class, 'registerPushToken'])->name('devices.push_token');
        Route::delete('/devices/{devicePublicId}', [MobileAuthController::class, 'revokeDevice'])->name('devices.revoke');

        Route::get('/settings', [MobileAuthController::class, 'settings'])->name('settings.show');
        Route::patch('/settings', [MobileAuthController::class, 'updateSettings'])->name('settings.update');
        Route::post('/settings/password', [MobileAuthController::class, 'updatePassword'])
            ->middleware('throttle:10,1')
            ->name('settings.password');
        Route::post('/settings/email', [MobileAuthController::class, 'requestEmailChange'])
            ->middleware('throttle:6,1')
            ->name('settings.email');
        Route::get('/account/safety', [MobileAuthController::class, 'safetyLists'])->name('account.safety');
        Route::get('/account/export', [MobileAuthController::class, 'exportPersonalData'])->name('account.export');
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
        Route::post('/moderation/appeals', [CreatorSocialApiController::class, 'submitAppeal'])->name('moderation.appeals.store');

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
        Route::post('/stories/{storyPublicId}/reply', [CommunicationAndGrowthApiController::class, 'replyToStory'])->name('stories.reply');
        Route::delete('/stories/{storyPublicId}', [ContentApiController::class, 'deleteStory'])->name('stories.destroy');
        Route::get('/creator/stories/archive', [ContentApiController::class, 'creatorStoryArchive'])->name('creator.stories.archive');

        // Phase 3: Commerce, Subscriptions, Native Billing & Creator Payouts
        Route::get('/creators/{creatorPublicId}/plans', [CommerceApiController::class, 'creatorPlans'])->name('creators.plans');
        Route::post('/creator/plans', [CommerceApiController::class, 'upsertCreatorPlan'])->name('creator.plans.upsert');
        Route::post('/quotes', [CommerceApiController::class, 'createQuote'])->name('quotes.create');
        Route::post('/orders', [CommerceApiController::class, 'createOrder'])
            ->middleware('idempotent:create_order')
            ->name('orders.create');
        Route::get('/orders/{orderPublicId}', [CommerceApiController::class, 'showOrder'])->name('orders.show');
        Route::post('/billing/verify', [CommerceApiController::class, 'verifyBilling'])->name('billing.verify');
        Route::post('/billing/restore', [CommerceApiController::class, 'restoreBilling'])->name('billing.restore');
        Route::get('/subscriptions', [CommerceApiController::class, 'subscriptions'])->name('subscriptions.index');
        Route::post('/subscriptions/{subscriptionPublicId}/cancel', [CommerceApiController::class, 'cancelSubscription'])->name('subscriptions.cancel');
        Route::get('/creator/earnings', [CommerceApiController::class, 'creatorEarnings'])->name('creator.earnings');
        Route::get('/creator/payouts', [CommerceApiController::class, 'creatorPayouts'])->name('creator.payouts.index');
        Route::post('/creator/payouts', [CommerceApiController::class, 'requestPayout'])
            ->middleware('idempotent:creator_payout')
            ->name('creator.payouts.store');

        // Phase 4: Messaging, Agora Live & Calls, Referrals, Notifications & Support
        Route::get('/conversations', [CommunicationAndGrowthApiController::class, 'conversations'])->name('conversations.index');
        Route::post('/conversations', [CommunicationAndGrowthApiController::class, 'openConversation'])->name('conversations.open');
        Route::get('/conversations/{conversationPublicId}/messages', [CommunicationAndGrowthApiController::class, 'conversationMessages'])->name('conversations.messages');
        Route::post('/conversations/{conversationPublicId}/messages', [CommunicationAndGrowthApiController::class, 'sendMessage'])->name('conversations.messages.send');
        Route::post('/conversations/{conversationPublicId}/read', [CommunicationAndGrowthApiController::class, 'markConversationRead'])->name('conversations.read');
        Route::post('/conversations/{conversationPublicId}/typing', [CommunicationAndGrowthApiController::class, 'sendTypingIndicator'])->name('conversations.typing');
        Route::post('/messages/{messagePublicId}/unlock', [CommunicationAndGrowthApiController::class, 'checkoutLockedMessageUnlock'])->name('messages.unlock');
        Route::post('/conversations/{conversationPublicId}/paid-send', [CommunicationAndGrowthApiController::class, 'checkoutPaidFanMessage'])->name('conversations.paid_send');

        Route::post('/live', [CommunicationAndGrowthApiController::class, 'startLive'])->name('live.start');
        Route::post('/live/{livePublicId}/join', [CommunicationAndGrowthApiController::class, 'joinLive'])->name('live.join');
        Route::post('/live/{livePublicId}/renew', [CommunicationAndGrowthApiController::class, 'renewLiveToken'])->name('live.renew');
        Route::post('/live/{livePublicId}/reconnecting', [CommunicationAndGrowthApiController::class, 'markLiveReconnecting'])->name('live.reconnecting');
        Route::post('/live/{livePublicId}/reconnected', [CommunicationAndGrowthApiController::class, 'markLiveReconnected'])->name('live.reconnected');
        Route::post('/live/{livePublicId}/kick', [CommunicationAndGrowthApiController::class, 'kickLiveParticipant'])->name('live.kick');
        Route::post('/live/{livePublicId}/chat-toggle', [CommunicationAndGrowthApiController::class, 'toggleLiveChat'])->name('live.chat_toggle');
        Route::post('/live/{livePublicId}/chat', [CommunicationAndGrowthApiController::class, 'postLiveChat'])->name('live.chat');
        Route::post('/live/{livePublicId}/end', [CommunicationAndGrowthApiController::class, 'endLive'])->name('live.end');

        Route::get('/calls', [CommunicationAndGrowthApiController::class, 'callHistory'])->name('calls.index');
        Route::post('/conversations/{conversationPublicId}/calls', [CommunicationAndGrowthApiController::class, 'initiateCall'])->name('calls.initiate');
        Route::post('/calls/{callPublicId}/token', [CommunicationAndGrowthApiController::class, 'renewCallToken'])->name('calls.token');
        Route::post('/calls/{callPublicId}/accept', [CommunicationAndGrowthApiController::class, 'acceptCall'])->name('calls.accept');
        Route::post('/calls/{callPublicId}/decline', [CommunicationAndGrowthApiController::class, 'declineCall'])->name('calls.decline');
        Route::post('/calls/{callPublicId}/end', [CommunicationAndGrowthApiController::class, 'endCall'])->name('calls.end');
        Route::post('/calls/{callPublicId}/video-upgrade/request', [CommunicationAndGrowthApiController::class, 'requestVideoUpgrade'])->name('calls.video_request');
        Route::post('/calls/{callPublicId}/video-upgrade/respond', [CommunicationAndGrowthApiController::class, 'respondVideoUpgrade'])->name('calls.video_respond');

        Route::get('/referrals', [CommunicationAndGrowthApiController::class, 'referralDashboard'])->name('referrals.index');
        Route::post('/referrals/claim', [CommunicationAndGrowthApiController::class, 'claimReferralCode'])->name('referrals.claim');

        Route::get('/notifications', [CommunicationAndGrowthApiController::class, 'notifications'])->name('notifications.index');
        Route::post('/notifications/{notificationPublicId}/read', [CommunicationAndGrowthApiController::class, 'markNotificationRead'])->name('notifications.read');
        Route::post('/notifications/read-all', [CommunicationAndGrowthApiController::class, 'markAllNotificationsRead'])->name('notifications.read_all');

        Route::get('/support/tickets', [CommunicationAndGrowthApiController::class, 'supportTickets'])->name('support.tickets.index');
        Route::post('/support/tickets', [CommunicationAndGrowthApiController::class, 'createSupportTicket'])->name('support.tickets.store');
        Route::get('/support/tickets/{ticketPublicId}', [CommunicationAndGrowthApiController::class, 'showSupportTicket'])->name('support.tickets.show');
        Route::post('/support/tickets/{ticketPublicId}/replies', [CommunicationAndGrowthApiController::class, 'replySupportTicket'])->name('support.tickets.reply');
    });
});
