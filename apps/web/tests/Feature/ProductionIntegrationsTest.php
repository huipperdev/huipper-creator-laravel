<?php

namespace Tests\Feature;

use App\Domains\Commerce\Adapters\StripeConnectAdapter;
use App\Domains\Commerce\Models\Order;
use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Configuration\Models\MobileClient;
use App\Domains\Content\Services\MalwareScannerService;
use App\Domains\Content\Services\MediaPipelineService;
use App\Domains\Content\Services\VideoTranscodingService;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Engagement\Jobs\DispatchPushNotificationJob;
use App\Domains\Identity\Models\UserDevice;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\Operations\Models\IntegrationConfig;
use App\Domains\Realtime\Events\LiveChatBroadcast;
use App\Domains\Realtime\Models\LiveSession;
use App\Domains\Realtime\Services\AgoraRtcService;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductionIntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private function createCreator(string $suffix): User
    {
        $creator = User::query()->create([
            'email' => "pi_creator_{$suffix}@example.com",
            'username' => "pi_creator_{$suffix}",
            'display_name' => "PI Creator {$suffix}",
            'password' => 'StrongPass!123',
            'primary_role' => 'creator',
            'account_state' => 'active',
            'creator_review_state' => 'approved',
            'email_verified_at' => now()->utc(),
        ]);

        CreatorProfile::query()->create([
            'user_id' => $creator->id,
            'headline' => 'Production Integration Creator',
            'bio' => 'Testing real-time, Stripe, push, S3, and receipt verification.',
            'profile_mode' => 'subscription',
            'allow_free_fan_messages' => true,
            'calls_enabled' => true,
            'calls_access_mode' => 'all_followers',
        ]);

        return $creator;
    }

    private function createFan(string $suffix): User
    {
        return User::query()->create([
            'email' => "pi_fan_{$suffix}@example.com",
            'username' => "pi_fan_{$suffix}",
            'display_name' => "PI Fan {$suffix}",
            'password' => 'StrongPass!123',
            'primary_role' => 'fan',
            'account_state' => 'active',
            'creator_review_state' => 'not_applied',
            'email_verified_at' => now()->utc(),
        ]);
    }

    private function createActiveMobileClientKey(): string
    {
        $key = 'pk_test_'.Str::random(24);
        MobileClient::query()->create([
            'name' => 'Test Mobile Client',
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

    public function test_track1_live_chat_broadcast_event_dispatched(): void
    {
        Event::fake([LiveChatBroadcast::class]);

        $creator = $this->createCreator('t1');
        $fan = $this->createFan('t1');

        $rtc = app(AgoraRtcService::class);
        $started = $rtc->startLiveSession($creator, 'Realtime Reverb Live', 'public');
        $session = $started['session'];

        $rtc->joinLiveSession($fan, $session);
        $rtc->postLiveChatMessage($fan, $session, 'Instant chat over Reverb!');

        Event::assertDispatched(LiveChatBroadcast::class, function (LiveChatBroadcast $e) use ($session): bool {
            return $e->livePublicId === $session->public_id
                && $e->message['body'] === 'Instant chat over Reverb!';
        });
    }

    public function test_track2_stripe_checkout_session_webhook_events_and_idor_return_page(): void
    {
        $creator = $this->createCreator('t2');
        $fan = $this->createFan('t2');
        $stranger = $this->createFan('t2_other');

        $plan = app(SubscriptionPlanAndCatalogService::class)->upsertCreatorPlan($creator, [
            'monthly_price_minor' => 1200,
            'benefit_description' => 'Monthly supporter access with studio drops.',
        ])['active_versions'][0];

        $commerce = app(CommerceCheckoutAndBillingService::class);
        $quote = $commerce->createQuote($fan, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $plan->public_id,
            'provider' => 'stripe_connect',
        ]);
        $order = $commerce->createOrderFromQuote($fan, $quote->public_id, 'web');

        // Checkout session adapter works deterministically in sandbox mode
        $adapter = app(StripeConnectAdapter::class);
        $session = $adapter->createCheckoutSession($order, 'http://127.0.0.1:8000/checkout/return/'.$order->public_id, 'http://127.0.0.1:8000/discover');
        $this->assertSame('sandbox', $session['mode']);
        $this->assertStringStartsWith('cs_sandbox_', $session['session_id']);

        // Stripe checkout.session.completed webhook settles order & balances ledger
        $payload = json_encode([
            'id' => 'evt_stripe_cs_1',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_live_test_1',
                    'payment_intent' => 'pi_live_test_1',
                    'client_reference_id' => $order->public_id,
                    'metadata' => ['order_public_id' => $order->public_id],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha256', $payload, (string) config('app.key'));

        $this->postJson('/api/v1/webhooks/stripe_connect', json_decode($payload, true), [
            'Stripe-Signature' => $sig,
        ])->assertOk()->assertJsonPath('data.status', 'paid');

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertTrue(app(LedgerService::class)->trialBalance('USD')['balanced']);

        // Return page allows owner, blocks stranger (IDOR)
        $this->actingAs($fan)->get("/checkout/return/{$order->public_id}")->assertOk();
        $this->actingAs($stranger)->get("/checkout/return/{$order->public_id}")->assertForbidden();

        // Stripe charge.dispute.created webhook opens dispute & freezes reserve
        $disputePayload = json_encode([
            'id' => 'evt_stripe_dp_1',
            'type' => 'charge.dispute.created',
            'data' => [
                'object' => [
                    'id' => 'dp_live_1',
                    'reason' => 'fraudulent',
                    'metadata' => ['order_public_id' => $order->public_id],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $disputeSig = hash_hmac('sha256', $disputePayload, (string) config('app.key'));

        $this->postJson('/api/v1/webhooks/stripe_connect', json_decode($disputePayload, true), [
            'Stripe-Signature' => $disputeSig,
        ])->assertOk()->assertJsonPath('data.status', 'disputed');

        $this->assertSame('disputed', $order->fresh()->status);
    }

    public function test_track3_fcm_http_v1_transport_unregistered_pruning_and_push_token_api(): void
    {
        Http::fake([
            'https://fcm.googleapis.com/v1/projects/huipper-prod/messages:send' => Http::sequence()
                ->push(['name' => 'projects/huipper-prod/messages/123'], 200)
                ->push(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
        ]);

        IntegrationConfig::query()->updateOrCreate(
            ['provider_key' => 'fcm'],
            [
                'display_name' => 'Firebase Cloud Messaging',
                'category' => 'push',
                'environment' => 'production',
                'enabled' => true,
                'encrypted_secrets' => Crypt::encryptString(json_encode([
                    'project_id' => 'huipper-prod',
                    'access_token' => 'fake_oauth_access_token',
                ], JSON_THROW_ON_ERROR)),
                'secret_fingerprint' => 'oken',
            ]
        );

        $fan = $this->createFan('t3');
        $clientKey = $this->createActiveMobileClientKey();
        $token = $fan->createToken('Pixel 9', ['client:fan_creator']);

        $device = UserDevice::query()->create([
            'user_id' => $fan->id,
            'device_name' => 'Pixel 9',
            'platform' => 'android',
            'personal_access_token_id' => $token->accessToken->id,
            'last_active_at' => now()->utc(),
        ]);

        // Register push token via /api/v1/devices/push-token
        $this->withHeaders([
            'X-Mobile-Client-Key' => $clientKey,
            'Authorization' => 'Bearer '.$token->plainTextToken,
        ])->postJson('/api/v1/devices/push-token', [
            'push_token' => 'fcm_live_device_token_abc',
            'platform' => 'android',
        ])->assertOk()->assertJsonPath('data.registered', true);

        $this->assertSame('fcm_live_device_token_abc', $device->fresh()->push_token);

        // First push succeeds (200) -> token preserved
        (new DispatchPushNotificationJob($fan->id, 'messaging', 'New DM', 'Secret locked text', true))->handle();
        $this->assertSame('fcm_live_device_token_abc', $device->fresh()->push_token);

        // Second push returns 404 UNREGISTERED -> token pruned while auth session remains active!
        (new DispatchPushNotificationJob($fan->id, 'messaging', 'New DM', 'Secret locked text', true))->handle();
        $this->assertNull($device->fresh()->push_token);
        $this->assertNull($device->fresh()->revoked_at);
    }

    public function test_track4_malware_scan_rejects_eicar_and_media_pipeline_supports_s3_disk(): void
    {
        // 1. EICAR malware rejection (tested in memory so host OS AV never quarantines test fixtures)
        $scan = app(MalwareScannerService::class)->scanBytes(MalwareScannerService::eicarSignature());
        $this->assertFalse($scan['clean']);
        $this->assertSame('EICAR-Test-Signature', $scan['threat']);
        $tmpPath = storage_path('app/private/video_fallback_test.tmp');

        // 2. Configurable S3 private media disk end-to-end upload + EXIF strip
        Storage::fake('s3');
        config(['filesystems.media_private_disk' => 's3']);

        $creator = $this->createCreator('t4');
        $img = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($img);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($img);

        $pipeline = app(MediaPipelineService::class);
        $session = $pipeline->initiateSession($creator, [
            'purpose' => 'post_image',
            'original_filename' => 'studio.png',
            'declared_mime' => 'image/png',
            'byte_size' => strlen($pngBytes),
            'sha256_checksum' => hash('sha256', $pngBytes),
        ]);
        $pipeline->writeChunk($creator, $session, $pngBytes);
        $asset = $pipeline->finalizeSession($creator, $session, 'Studio synth photo');

        $this->assertSame('ready', $asset->processing_state);
        Storage::disk('s3')->assertExists($asset->private_original_path);
        Storage::disk('s3')->assertExists($asset->private_derivative_path);

        // 3. VideoTranscodingService returns graceful fallback when binary missing
        config(['services.media.ffmpeg_bin' => 'nonexistent_ffmpeg_binary_xyz']);
        $res = app(VideoTranscodingService::class)->transcode($tmpPath, $tmpPath.'.mp4', $tmpPath.'.jpg');
        $this->assertFalse($res['transcoded']);
        $this->assertSame('ffmpeg_unavailable', $res['reason']);
    }

    public function test_track5_native_store_receipt_verifier_accepts_valid_and_rejects_tampered(): void
    {
        $creator = $this->createCreator('t5');
        $fan = $this->createFan('t5');
        $clientKey = $this->createActiveMobileClientKey();
        $token = $fan->createToken('iPhone 16', ['client:fan_creator']);

        $order = Order::query()->create([
            'buyer_user_id' => $fan->id,
            'creator_user_id' => $creator->id,
            'product_type' => 'ppv_post',
            'product_ref_id' => 1,
            'channel' => 'ios',
            'provider' => 'apple_app_store',
            'environment' => 'sandbox',
            'currency' => 'USD',
            'gross_amount_minor' => 499,
            'commission_bps_snapshot' => 2000,
            'status' => 'payment_pending',
        ]);

        // Tampered transaction rejected (422 INVALID_STORE_RECEIPT)
        $this->withHeaders([
            'X-Mobile-Client-Key' => $clientKey,
            'Authorization' => 'Bearer '.$token->plainTextToken,
        ])->postJson('/api/v1/billing/verify', [
            'order_public_id' => $order->public_id,
            'provider_event_id' => 'evt_bad_1',
            'provider_transaction_id' => 'tampered_tx_999',
        ])->assertStatus(422)->assertJsonPath('error.code', 'INVALID_STORE_RECEIPT');

        // Valid sandbox StoreKit receipt settles order
        $this->withHeaders([
            'X-Mobile-Client-Key' => $clientKey,
            'Authorization' => 'Bearer '.$token->plainTextToken,
        ])->postJson('/api/v1/billing/verify', [
            'order_public_id' => $order->public_id,
            'provider_event_id' => 'evt_apple_ok_1',
            'provider_transaction_id' => 'apple_tx_10001',
            'receipt_data' => 'signed_jws_sandbox_ok',
        ])->assertOk()->assertJsonPath('data.status', 'paid');
    }
}
