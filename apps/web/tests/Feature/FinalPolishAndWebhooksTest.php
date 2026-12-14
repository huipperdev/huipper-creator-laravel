<?php

namespace Tests\Feature;

use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Configuration\Models\MobileClient;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Messaging\Services\MessagingService;
use App\Domains\Payout\Models\PayoutDestination;
use App\Domains\Realtime\Events\LiveChatBroadcast;
use App\Domains\Realtime\Events\RealtimeSessionBroadcast;
use App\Domains\Realtime\Services\AgoraRtcService;
use App\Domains\Subscription\Models\Subscription;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinalPolishAndWebhooksTest extends TestCase
{
    use RefreshDatabase;

    private function makeActor(string $prefix, string $role = 'fan'): User
    {
        $u = User::query()->create([
            'email' => "{$prefix}@example.com",
            'username' => $prefix,
            'display_name' => ucfirst($prefix),
            'password' => 'StrongPass!123',
            'primary_role' => $role,
            'account_state' => 'active',
            'creator_review_state' => $role === 'creator' ? 'approved' : 'not_applied',
            'email_verified_at' => now()->utc(),
        ]);

        if ($role === 'creator') {
            CreatorProfile::query()->create([
                'user_id' => $u->id,
                'headline' => 'Creator',
                'bio' => 'Recurring webhook & realtime test creator.',
                'profile_mode' => 'subscription',
                'message_policy' => 'free_eligible',
                'call_policy' => 'approved_contacts',
                'allow_free_fan_messages' => true,
                'calls_enabled' => true,
                'calls_access_mode' => 'all_followers',
            ]);
        }

        return $u->fresh();
    }

    private function makeJws(array $payload): string
    {
        $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'ES256'])), '+/', '-_'), '=');
        $body = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');

        return "{$header}.{$body}.signature";
    }

    public function test_stripe_connect_account_updated_and_recurring_subscription_webhooks(): void
    {
        $creator = $this->makeActor('fp_cr1', 'creator');
        $fan = $this->makeActor('fp_fan1', 'fan');

        $dest = PayoutDestination::query()->create([
            'creator_user_id' => $creator->id,
            'provider' => 'stripe_connect',
            'provider_account_ref' => 'acct_live_verify_123',
            'masked_label' => 'Stripe Connect ••123',
            'country_code' => 'US',
            'currency' => 'USD',
            'verification_status' => 'pending',
            'is_default' => true,
        ]);

        // 1. Stripe Connect account.updated marks payout destination verified
        $acctPayload = json_encode([
            'id' => 'evt_acct_upd_1',
            'type' => 'account.updated',
            'data' => [
                'object' => [
                    'id' => 'acct_live_verify_123',
                    'payouts_enabled' => true,
                ],
            ],
        ]);
        $acctSig = hash_hmac('sha256', $acctPayload, (string) config('app.key'));
        $this->call('POST', '/api/v1/webhooks/stripe_connect', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $acctSig,
        ], $acctPayload)->assertOk()->assertJsonPath('data.verification_status', 'verified');

        $this->assertSame('verified', $dest->fresh()->verification_status);

        // 2. Stripe invoice.paid -> invoice.payment_failed -> customer.subscription.deleted
        $plan = app(SubscriptionPlanAndCatalogService::class)->upsertCreatorPlan($creator, [
            'monthly_price_minor' => 1200,
            'benefit_description' => 'Monthly recurring tier.',
        ])['active_versions'][0];
        $commerce = app(CommerceCheckoutAndBillingService::class);
        $q = $commerce->createQuote($fan, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $plan->public_id,
            'provider' => 'stripe_connect',
        ]);
        $o = $commerce->createOrderFromQuote($fan, $q->public_id, 'web');
        $commerce->recordVerifiedPayment($o, 'evt_init_sub', 'pi_init_sub', null, 'sub_stripe_live_99');

        $renewEnd = now()->utc()->addDays(65)->timestamp;
        $renewPayload = json_encode([
            'id' => 'evt_inv_paid_1',
            'type' => 'invoice.paid',
            'data' => [
                'object' => [
                    'id' => 'in_1',
                    'subscription' => 'sub_stripe_live_99',
                    'lines' => ['data' => [['period' => ['end' => $renewEnd]]]],
                ],
            ],
        ]);
        $this->call('POST', '/api/v1/webhooks/stripe_connect', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => hash_hmac('sha256', $renewPayload, (string) config('app.key')),
        ], $renewPayload)->assertOk()->assertJsonPath('data.status', 'active');

        $sub = Subscription::query()->where('provider_subscription_id', 'sub_stripe_live_99')->firstOrFail();
        $this->assertSame($renewEnd, $sub->paid_through_at_utc->timestamp);

        $failPayload = json_encode([
            'id' => 'evt_inv_fail_1',
            'type' => 'invoice.payment_failed',
            'data' => ['object' => ['subscription' => 'sub_stripe_live_99']],
        ]);
        $this->call('POST', '/api/v1/webhooks/stripe_connect', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => hash_hmac('sha256', $failPayload, (string) config('app.key')),
        ], $failPayload)->assertOk()->assertJsonPath('data.status', 'grace');

        $delPayload = json_encode([
            'id' => 'evt_sub_del_1',
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => ['id' => 'sub_stripe_live_99']],
        ]);
        $this->call('POST', '/api/v1/webhooks/stripe_connect', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => hash_hmac('sha256', $delPayload, (string) config('app.key')),
        ], $delPayload)->assertOk()->assertJsonPath('data.status', 'expired');
    }

    public function test_apple_v2_jws_and_google_play_rtdn_webhooks_and_call_reverb_and_mobile_safety_apis(): void
    {
        $creator = $this->makeActor('fp_cr2', 'creator');
        $fan = $this->makeActor('fp_fan2', 'fan');

        $plan = app(SubscriptionPlanAndCatalogService::class)->upsertCreatorPlan($creator, [
            'monthly_price_minor' => 999,
            'benefit_description' => 'Mobile native subscription.',
        ])['active_versions'][0];
        \App\Domains\Commerce\Models\ProviderProductMapping::query()
            ->where('product_ref_id', $plan->id)
            ->update(['readiness_state' => 'ready']);
        $commerce = app(CommerceCheckoutAndBillingService::class);

        // 1. Apple App Store Server Notifications v2 (signedPayload JWS) DID_RENEW & REVOKE
        $qa = $commerce->createQuote($fan, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $plan->public_id,
            'provider' => 'apple_app_store',
        ]);
        $oa = $commerce->createOrderFromQuote($fan, $qa->public_id, 'ios');
        $commerce->recordVerifiedPayment($oa, 'evt_apple_init', 'tx_apple_orig_1', null, 'orig_apple_sub_1');

        $txJws = $this->makeJws([
            'originalTransactionId' => 'orig_apple_sub_1',
            'expiresDate' => now()->utc()->addDays(45)->timestamp * 1000,
        ]);
        $appleBody = json_encode([
            'signedPayload' => $this->makeJws([
                'notificationType' => 'DID_RENEW',
                'notificationUUID' => 'apple-uuid-renew-1',
                'data' => ['signedTransactionInfo' => $txJws],
            ]),
        ]);
        $this->call('POST', '/api/v1/webhooks/apple_app_store', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $appleBody, (string) config('app.key')),
        ], $appleBody)->assertOk()->assertJsonPath('data.status', 'active');

        // 2. Google Play RTDN (Pub/Sub base64) notificationType 12 = REVOKED
        $fanPlay = $this->makeActor('fp_fan_play', 'fan');
        $qg = $commerce->createQuote($fanPlay, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $plan->public_id,
            'provider' => 'google_play',
        ]);
        $og = $commerce->createOrderFromQuote($fanPlay, $qg->public_id, 'android');
        $commerce->recordVerifiedPayment($og, 'evt_play_init', 'tx_play_1', null, 'play_token_xyz_1');

        $rtdnData = base64_encode(json_encode([
            'subscriptionNotification' => [
                'notificationType' => 12,
                'purchaseToken' => 'play_token_xyz_1',
            ],
        ]));
        $playBody = json_encode([
            'message' => [
                'messageId' => 'pubsub-msg-revoke-1',
                'data' => $rtdnData,
            ],
        ]);
        $this->call('POST', '/api/v1/webhooks/google_play', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $playBody, (string) config('app.key')),
        ], $playBody)->assertOk()->assertJsonPath('data.status', 'revoked');

        // 3. AgoraRtcService broadcasts Reverb events for call accept, video upgrade, end & live chat toggle
        Event::fake([RealtimeSessionBroadcast::class, LiveChatBroadcast::class]);
        $rtc = app(AgoraRtcService::class);
        $conv = app(MessagingService::class)->openOrGetConversation($fan, $creator);
        $call = $rtc->initiateCall($fan, $conv, 'audio')['call'];
        $rtc->acceptCall($creator, $call);
        $rtc->requestVideoUpgrade($fan, $call->fresh());
        $rtc->respondVideoUpgrade($creator, $call->fresh(), true);
        $rtc->endCall($fan, $call->fresh());

        Event::assertDispatched(RealtimeSessionBroadcast::class, fn ($e) => $e->eventType === 'call_accepted');
        Event::assertDispatched(RealtimeSessionBroadcast::class, fn ($e) => $e->eventType === 'call_video_upgrade_requested');
        Event::assertDispatched(RealtimeSessionBroadcast::class, fn ($e) => $e->eventType === 'call_video_upgrade_responded');
        Event::assertDispatched(RealtimeSessionBroadcast::class, fn ($e) => $e->eventType === 'call_ended');

        $live = $rtc->startLiveSession($creator, 'Broadcast Check', 'public')['session'];
        $rtc->setLiveChatDisabled($creator, $live, true);
        Event::assertDispatched(LiveChatBroadcast::class);

        // 4. Mobile safety lists + authenticated change password & email change
        $clientKey = 'pk_fp_'.Str::random(24);
        MobileClient::query()->create([
            'name' => 'FP Client',
            'environment' => 'sandbox',
            'client_key' => $clientKey,
            'website_origin' => 'http://127.0.0.1:8000',
            'api_base_url' => 'http://127.0.0.1:8000/api/v1',
            'websocket_origin' => 'ws://127.0.0.1:8080',
            'feature_flags' => [],
            'status' => 'active',
        ]);
        $token = $fan->createToken('TestDevice', ['client:fan_creator'])->plainTextToken;
        $headers = ['X-Mobile-Client-Key' => $clientKey, 'Authorization' => 'Bearer '.$token];

        $this->withHeaders($headers)->postJson("/api/v1/users/{$creator->public_id}/mute")->assertOk();
        $this->withHeaders($headers)
            ->getJson('/api/v1/account/safety')
            ->assertOk()
            ->assertJsonCount(1, 'data.muted_users');

        $this->withHeaders($headers)->postJson('/api/v1/settings/email', [
            'current_password' => 'StrongPass!123',
            'new_email' => 'fp_fan2_new@example.com',
        ])->assertOk()->assertJsonPath('data.pending_email', 'fp_fan2_new@example.com');

        $this->withHeaders($headers)->postJson('/api/v1/settings/password', [
            'current_password' => 'StrongPass!123',
            'password' => 'UpdatedStrong#2026',
            'password_confirmation' => 'UpdatedStrong#2026',
        ])->assertOk()->assertJsonPath('data.updated', true);
        $this->assertTrue(Hash::check('UpdatedStrong#2026', $fan->fresh()->password));
    }
}
