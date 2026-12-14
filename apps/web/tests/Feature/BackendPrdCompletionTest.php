<?php

namespace Tests\Feature;

use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Configuration\Models\MobileClient;
use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Creator\Services\CreatorOnboardingService;
use App\Domains\Engagement\Models\SupportTicket;
use App\Domains\Identity\Models\AccountDeletionRequest;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\Messaging\Models\Message;
use App\Domains\Messaging\Services\MessagingService;
use App\Domains\Operations\Models\ExportJob;
use App\Domains\Payout\Models\PayoutDestination;
use App\Domains\Payout\Services\CreatorEarningsAndPayoutService;
use App\Domains\Realtime\Models\CallSession;
use App\Domains\Realtime\Models\LiveSession;
use App\Domains\Realtime\Services\AgoraRtcService;
use App\Domains\Subscription\Models\Subscription;
use App\Domains\Subscription\Models\SubscriptionPlanVersion;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BackendPrdCompletionTest extends TestCase
{
    use RefreshDatabase;

    private function createCreator(string $suffix): User
    {
        $creator = User::query()->create([
            'email' => "bp_cr_{$suffix}@example.com",
            'username' => "bp_cr_{$suffix}",
            'display_name' => "BP Creator {$suffix}",
            'password' => 'StrongPass!123',
            'primary_role' => 'creator',
            'account_state' => 'active',
            'creator_review_state' => 'approved',
            'email_verified_at' => now()->utc(),
        ]);

        CreatorProfile::query()->create([
            'user_id' => $creator->id,
            'headline' => 'Creator',
            'bio' => 'Backend PRD completion test creator.',
            'profile_mode' => 'subscription',
            'message_policy' => 'free_eligible',
            'call_policy' => 'approved_contacts',
            'allow_free_fan_messages' => true,
            'calls_enabled' => true,
            'calls_access_mode' => 'all_followers',
        ]);

        return $creator;
    }

    private function createFan(string $suffix): User
    {
        return User::query()->create([
            'email' => "bp_fan_{$suffix}@example.com",
            'username' => "bp_fan_{$suffix}",
            'display_name' => "BP Fan {$suffix}",
            'password' => 'StrongPass!123',
            'primary_role' => 'fan',
            'account_state' => 'active',
            'creator_review_state' => 'not_applied',
            'email_verified_at' => now()->utc(),
        ]);
    }

    private function createOwnerAdmin(bool $stepUp = true): User
    {
        $admin = User::query()->create([
            'email' => 'bp_owner@example.com',
            'username' => 'bp_owner',
            'display_name' => 'Owner Admin',
            'password' => 'StrongPass!123',
            'primary_role' => 'fan',
            'account_state' => 'active',
            'creator_review_state' => 'not_applied',
            'email_verified_at' => now()->utc(),
            'step_up_verified_until' => $stepUp ? now()->utc()->addMinutes(15) : null,
        ]);
        $admin->forceFill(['is_staff_admin' => true, 'is_owner_admin' => true])->save();

        return $admin->fresh();
    }

    private function createClientKey(): string
    {
        $key = 'pk_bp_'.Str::random(24);
        MobileClient::query()->create([
            'name' => 'BP Mobile Client',
            'environment' => 'sandbox',
            'client_key' => $key,
            'website_origin' => 'http://127.0.0.1:8000',
            'api_base_url' => 'http://127.0.0.1:8000/api/v1',
            'websocket_origin' => 'ws://127.0.0.1:8080',
            'feature_flags' => [],
            'status' => 'active',
        ]);

        return $key;
    }

    public function test_policy_sync_enforcement_dm_attachments_and_subscription_to_free_wind_down(): void
    {
        $creator = $this->createCreator('pol1');
        $fan = $this->createFan('pol1');
        $subFan = $this->createFan('pol2');

        $onboarding = app(CreatorOnboardingService::class);
        $messaging = app(MessagingService::class);

        // Give subFan an active subscription
        $plan = app(SubscriptionPlanAndCatalogService::class)->upsertCreatorPlan($creator, [
            'monthly_price_minor' => 1000,
            'benefit_description' => 'Monthly supporter tier.',
        ])['active_versions'][0];
        $commerce = app(CommerceCheckoutAndBillingService::class);
        $quote = $commerce->createQuote($subFan, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $plan->public_id,
            'provider' => 'sandbox_web',
        ]);
        $order = $commerce->createOrderFromQuote($subFan, $quote->public_id, 'web');
        $commerce->recordVerifiedPayment($order, 'evt_bp_sub_1', 'tx_bp_sub_1');

        // 1. message_policy = off blocks fan messages; call_policy = off blocks calls
        $onboarding->updateProfile($creator, ['message_policy' => 'off', 'call_policy' => 'off']);
        $conv = $messaging->openOrGetConversation($fan, $creator);

        try {
            $messaging->sendMessage($fan, $conv, ['body' => 'Hello while off']);
            $this->fail('Expected AuthorizationException when message_policy is off.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        try {
            app(AgoraRtcService::class)->initiateCall($fan, $conv, 'audio');
            $this->fail('Expected AuthorizationException when call_policy is off.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // 2. paid_sending with subscriber exemption: non-subscriber blocked, subscriber allowed free!
        $onboarding->updateProfile($creator, [
            'message_policy' => 'paid_sending',
            'paid_message_send_price_minor' => 300,
            'paid_send_subscriber_exempt' => true,
        ]);

        try {
            $messaging->sendMessage($fan, $conv, ['body' => 'Non-subscriber free try']);
            $this->fail('Expected ValidationException payment_required for non-subscriber.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $subConv = $messaging->openOrGetConversation($subFan, $creator);
        $delivered = $messaging->sendMessage($subFan, $subConv, ['body' => 'Subscriber exempt DM']);
        $this->assertSame('delivered', $delivered->delivery_status);

        // 3. Locked DM attachment redacted for fan until unlocked, visible to creator
        $asset = MediaAsset::query()->create([
            'owner_user_id' => $creator->id,
            'purpose' => 'post_image',
            'media_kind' => 'image',
            'private_original_path' => 'private/dm.png',
            'detected_mime' => 'image/png',
            'source_bytes' => 128,
            'sha256_checksum' => hash('sha256', 'dm_att'),
            'processing_state' => 'ready',
            'moderation_state' => 'approved',
        ]);

        $lockedMsg = $messaging->sendMessage($creator, $conv, [
            'body' => 'Secret photo message',
            'is_locked' => true,
            'unlock_price_minor' => 500,
            'media_public_ids' => [$asset->public_id],
        ]);
        $fanSerialized = $messaging->serializeMessageForViewer($lockedMsg, $fan);
        $this->assertEmpty($fanSerialized['attachments']);
        $creatorSerialized = $messaging->serializeMessageForViewer($lockedMsg, $creator);
        $this->assertCount(1, $creatorSerialized['attachments']);

        // 4. Switching profile_mode subscription -> free archives active plan versions & cancels renewals at period end
        $onboarding->updateProfile($creator, ['profile_mode' => 'free']);
        $this->assertSame('archived', SubscriptionPlanVersion::query()->find($plan->id)->status);
        $sub = Subscription::query()->where('fan_user_id', $subFan->id)->firstOrFail();
        $this->assertTrue($sub->cancel_at_period_end);
        $this->assertSame('canceled_at_period_end', $sub->status);
    }

    public function test_mobile_api_reset_settings_export_rtc_renew_kick_chat_toggle_calls_and_story_reply(): void
    {
        $creator = $this->createCreator('api1');
        $fan = $this->createFan('api1');
        $clientKey = $this->createClientKey();

        $fanToken = $fan->createToken('Pixel', ['client:fan_creator'])->plainTextToken;
        $creatorToken = $creator->createToken('iPhone', ['client:fan_creator'])->plainTextToken;

        $fanHeaders = ['X-Mobile-Client-Key' => $clientKey, 'Authorization' => 'Bearer '.$fanToken];
        $creatorHeaders = ['X-Mobile-Client-Key' => $clientKey, 'Authorization' => 'Bearer '.$creatorToken];

        // 1. Mobile settings GET & PATCH + Personal Data Export (API & Web)
        $this->withHeaders($fanHeaders)->getJson('/api/v1/settings')->assertOk();
        $this->withHeaders($fanHeaders)->patchJson('/api/v1/settings', [
            'display_name' => 'Updated Fan Name',
            'theme_preference' => 'dark',
            'notification_preferences' => ['marketing_email' => true],
        ])->assertOk()->assertJsonPath('data.theme_preference', 'dark');

        $this->withHeaders($fanHeaders)
            ->getJson('/api/v1/account/export')
            ->assertOk()
            ->assertJsonPath('data.account.public_id', $fan->public_id);

        $this->actingAs($fan)->get('/settings/data-export')->assertOk();

        // 2. Story reply-to-story endpoint
        $storyAsset = MediaAsset::query()->create([
            'owner_user_id' => $creator->id,
            'purpose' => 'story_photo',
            'media_kind' => 'image',
            'private_original_path' => 'private/s.png',
            'detected_mime' => 'image/png',
            'source_bytes' => 100,
            'sha256_checksum' => hash('sha256', 's_att'),
            'processing_state' => 'ready',
            'moderation_state' => 'approved',
        ]);
        $story = Story::query()->create([
            'creator_user_id' => $creator->id,
            'media_asset_id' => $storyAsset->id,
            'caption' => 'Behind the scenes!',
            'access_mode' => 'public_free',
            'state' => 'published',
            'published_at_utc' => now()->utc(),
            'expires_at_utc' => now()->utc()->addHours(24),
            'archive_until_utc' => now()->utc()->addDays(30),
        ]);

        $this->withHeaders($fanHeaders)
            ->postJson("/api/v1/stories/{$story->public_id}/reply", ['body' => 'Loved this story!'])
            ->assertCreated()
            ->assertJsonPath('data.payment_required', false);

        // 3. Live start -> join -> renew -> reconnecting -> reconnected -> chat-toggle -> kick
        $this->app['auth']->forgetGuards();
        $startRes = $this->withHeaders($creatorHeaders)
            ->postJson('/api/v1/live', ['title' => 'Studio Live', 'access_mode' => 'public'])
            ->assertCreated();
        $liveId = $startRes->json('data.live_public_id');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($fanHeaders)->postJson("/api/v1/live/{$liveId}/join")->assertOk();
        $this->withHeaders($fanHeaders)->postJson("/api/v1/live/{$liveId}/renew")->assertOk()->assertJsonStructure(['data' => ['rtc' => ['rtc_token']]]);

        $this->app['auth']->forgetGuards();
        $this->withHeaders($creatorHeaders)->postJson("/api/v1/live/{$liveId}/reconnecting")->assertOk()->assertJsonPath('data.status', 'reconnecting');
        $this->withHeaders($creatorHeaders)->postJson("/api/v1/live/{$liveId}/reconnected")->assertOk()->assertJsonPath('data.status', 'live');

        $this->withHeaders($creatorHeaders)->postJson("/api/v1/live/{$liveId}/chat-toggle", ['chat_disabled' => true])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeaders($fanHeaders)->postJson("/api/v1/live/{$liveId}/chat", ['body' => 'Should fail'])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withHeaders($creatorHeaders)->postJson("/api/v1/live/{$liveId}/kick", [
            'target_public_id' => $fan->public_id,
            'reason' => 'Spamming live chat',
        ])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeaders($fanHeaders)->postJson("/api/v1/live/{$liveId}/renew")->assertForbidden();

        // 4. 1:1 Call initiate -> accept -> token renew -> end -> GET /api/v1/calls history
        $convId = DB::table('conversations')->where('fan_user_id', $fan->id)->value('public_id');
        $this->withHeaders($fanHeaders)->postJson("/api/v1/conversations/{$convId}/typing")->assertOk();
        $callRes = $this->withHeaders($fanHeaders)->postJson("/api/v1/conversations/{$convId}/calls", ['call_type' => 'audio'])->assertCreated();
        $callId = $callRes->json('data.call_public_id');
        $this->app['auth']->forgetGuards();
        $this->withHeaders($creatorHeaders)->postJson("/api/v1/calls/{$callId}/accept")->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeaders($fanHeaders)->postJson("/api/v1/calls/{$callId}/token")->assertOk()->assertJsonStructure(['data' => ['rtc' => ['rtc_token']]]);
        $this->withHeaders($fanHeaders)->postJson("/api/v1/calls/{$callId}/end")->assertOk();
        $this->withHeaders($fanHeaders)->getJson('/api/v1/calls')->assertOk()->assertJsonCount(1, 'data.calls');

        // 5. Mobile forgot-password & reset-password revokes old Sanctum tokens
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['X-Mobile-Client-Key' => $clientKey])
            ->postJson('/api/v1/auth/forgot-password', ['email' => $fan->email])
            ->assertOk();

        $plainToken = 'mob_reset_'.Str::random(40);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $fan->email_normalized],
            ['token' => Hash::make($plainToken), 'created_at' => now()->utc()]
        );

        $this->withHeaders(['X-Mobile-Client-Key' => $clientKey])
            ->postJson('/api/v1/auth/reset-password', [
                'token' => $plainToken,
                'email' => $fan->email,
                'password' => 'MobileReset#2026',
                'password_confirmation' => 'MobileReset#2026',
            ])->assertOk()->assertJsonPath('data.reset', true);

        $this->assertTrue(Hash::check('MobileReset#2026', $fan->fresh()->password));
        $this->assertSame(0, $fan->tokens()->count());
    }

    public function test_outbox_worker_account_purge_operational_cleanup_and_admin_controls(): void
    {
        $admin = $this->createOwnerAdmin(stepUp: true);
        $creator = $this->createCreator('adm1');
        $fan = $this->createFan('adm1');

        // 1. Report message & live_session + bulk moderation per-item stale check
        $conv = app(MessagingService::class)->openOrGetConversation($fan, $creator);
        $msg = app(MessagingService::class)->sendMessage($fan, $conv, ['body' => 'Abusive DM']);
        $live = app(AgoraRtcService::class)->startLiveSession($creator, 'Reportable Live', 'public')['session'];

        $this->actingAs($creator)->post('/reports', [
            'target_type' => 'message',
            'target_public_id' => $msg->public_id,
            'reason_code' => 'harassment',
        ])->assertRedirect();

        $this->actingAs($fan)->post('/reports', [
            'target_type' => 'live_session',
            'target_public_id' => $live->public_id,
            'reason_code' => 'harassment',
        ])->assertRedirect();

        $post = Post::query()->create([
            'creator_user_id' => $creator->id,
            'caption' => 'Bulk moderate me',
            'access_mode' => 'public_free',
            'state' => 'published',
            'current_version' => 2,
            'published_at_utc' => now()->utc(),
        ]);

        $this->actingAs($admin)->post('/admin/moderation/bulk', [
            'action_taken' => 'quarantine',
            'reason' => 'Bulk safety review',
            'items' => [
                ['target_type' => 'post', 'target_public_id' => $post->public_id, 'expected_version' => 1], // stale!
                ['target_type' => 'message', 'target_public_id' => $msg->public_id],
            ],
        ])->assertRedirect();
        $this->assertSame('published', $post->fresh()->state); // stale revision protected!
        $this->assertSame('deleted', Message::query()->find($msg->id)->delivery_status);

        // 2. Admin user support_notes, ticket internal note, email test delivery
        $this->actingAs($admin)->post("/admin/users/{$fan->public_id}/support-notes", [
            'support_notes' => 'VIP verification checked.',
            'reason' => 'Recorded support context',
        ])->assertRedirect();
        $this->assertSame('VIP verification checked.', $fan->fresh()->support_notes);

        $ticket = SupportTicket::query()->create([
            'user_id' => $fan->id,
            'category' => 'account',
            'subject' => 'Internal note check',
            'status' => 'open',
            'priority' => 'normal',
        ]);
        $this->actingAs($admin)->post("/admin/support-cms/tickets/{$ticket->public_id}", [
            'status' => 'in_progress',
            'reply_body' => 'Staff-only investigation note',
            'is_internal_note' => true,
        ])->assertRedirect();
        $this->assertDatabaseHas('support_ticket_replies', [
            'ticket_id' => $ticket->id,
            'is_internal_note' => true,
            'body' => 'Staff-only investigation note',
        ]);

        $this->actingAs($admin)->post('/admin/support-cms/email-templates/welcome_fan/test', [
            'recipient_email' => 'qa@example.com',
        ])->assertRedirect();

        // 3. Manual audited ledger adjustment (balanced!) & failed payout retry
        $this->actingAs($admin)->post('/admin/payouts/manual-adjustment', [
            'creator_public_id' => $creator->public_id,
            'direction' => 'credit_creator',
            'amount_minor' => 10000,
            'currency' => 'USD',
            'reason' => 'Creator launch bonus credit adjustment',
        ])->assertRedirect();
        $this->assertTrue(app(LedgerService::class)->trialBalance('USD')['balanced']);

        PayoutDestination::query()->create([
            'creator_user_id' => $creator->id,
            'provider' => 'stripe_connect',
            'provider_account_ref' => 'acct_test_1',
            'masked_label' => 'Stripe •••• 4242',
            'country_code' => 'US',
            'currency' => 'USD',
            'verification_status' => 'verified',
            'is_default' => true,
        ]);
        $payoutSvc = app(CreatorEarningsAndPayoutService::class);
        $payout = $payoutSvc->requestWithdrawal($creator, 5000, 'USD');
        $payoutSvc->adminTransitionPayout($admin, $payout, 'fail', 'Bank routing temporary error');

        $this->actingAs($admin)->post("/admin/payouts/{$payout->public_id}/retry", [
            'reason' => 'Retrying after bank confirmation',
        ])->assertRedirect();
        $this->assertSame(2, DB::table('payout_requests')->where('creator_user_id', $creator->id)->count());

        // 4. Outbox consumer command processes pending events
        $this->assertGreaterThan(0, DB::table('outbox_events')->where('status', 'pending')->count());
        $this->artisan('outbox:process')->assertSuccessful();
        $this->assertSame(0, DB::table('outbox_events')->where('status', 'pending')->count());

        // 5. Ops cleanup command (expired 7d export, 60s reconnecting live, 30s ringing call)
        Storage::disk('local')->put('exports/old.csv', "a,b\n1,2\n");
        $export = ExportJob::query()->create([
            'requested_by_user_id' => $admin->id,
            'export_type' => 'orders_ledger',
            'required_capability' => 'finance',
            'status' => 'completed',
            'file_disk_path' => 'exports/old.csv',
            'expires_at_utc' => now()->utc()->subHour(),
        ]);
        $live->update(['status' => 'reconnecting', 'reconnect_deadline_utc' => now()->utc()->subSeconds(5)]);
        $staleCall = CallSession::query()->create([
            'conversation_id' => $conv->id,
            'caller_user_id' => $fan->id,
            'callee_user_id' => $creator->id,
            'call_type' => 'audio',
            'status' => 'ringing',
            'agora_channel_name' => 'call_stale_1',
            'ring_expires_at_utc' => now()->utc()->subSeconds(5),
        ]);

        $this->artisan('ops:cleanup-expired')->assertSuccessful();
        $this->assertNull($export->fresh()->file_disk_path);
        $this->assertSame('ended', $live->fresh()->status);
        $this->assertSame('missed', $staleCall->fresh()->status);

        // 6. Account deletion purge anonymizes PII while preserving audit/ledger records
        AccountDeletionRequest::query()->create([
            'user_id' => $fan->id,
            'status' => 'scheduled',
            'reason' => 'Leaving platform',
            'scheduled_purge_at' => now()->utc()->subMinute(),
        ]);
        $this->artisan('accounts:purge-deleted')->assertSuccessful();
        $purgedFan = $fan->fresh();
        $this->assertSame('deleted', $purgedFan->account_state);
        $this->assertSame('Deleted User', $purgedFan->display_name);
        $this->assertStringEndsWith('@deleted.invalid', $purgedFan->email);
        $this->assertNull($purgedFan->support_notes);
    }
}
