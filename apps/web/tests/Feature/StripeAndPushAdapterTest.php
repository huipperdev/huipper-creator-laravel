<?php

namespace Tests\Feature;

use App\Domains\Commerce\Adapters\StripeConnectAdapter;
use App\Domains\Commerce\Models\Order;
use App\Domains\Engagement\Jobs\DispatchPushNotificationJob;
use App\Domains\Identity\Models\UserDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class StripeAndPushAdapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_stripe_connect_adapter_sandbox_intent_and_hmac_webhook_verification(): void
    {
        $creator = User::query()->create([
            'email' => 'sc_cr@example.com',
            'username' => 'sc_creator',
            'display_name' => 'Stripe Creator',
            'password' => 'StrongPass!123',
            'primary_role' => 'creator',
            'account_state' => 'active',
            'creator_review_state' => 'approved',
            'email_verified_at' => now()->utc(),
        ]);

        $fan = User::query()->create([
            'email' => 'sc_fan@example.com',
            'username' => 'sc_fan',
            'display_name' => 'Stripe Fan',
            'password' => 'StrongPass!123',
            'primary_role' => 'fan',
            'account_state' => 'active',
            'creator_review_state' => 'not_applied',
            'email_verified_at' => now()->utc(),
        ]);

        $order = Order::query()->create([
            'buyer_user_id' => $fan->id,
            'creator_user_id' => $creator->id,
            'product_type' => 'ppv_post',
            'product_ref_id' => 1,
            'channel' => 'web',
            'provider' => 'stripe_connect',
            'environment' => 'sandbox',
            'currency' => 'USD',
            'gross_amount_minor' => 999,
            'status' => 'payment_pending',
        ]);

        $adapter = app(StripeConnectAdapter::class);
        $intent = $adapter->createPaymentIntent($order);
        $this->assertSame('sandbox', $intent['mode']);
        $this->assertStringStartsWith('pi_sandbox_', $intent['payment_intent_id']);

        $rawPayload = json_encode(['id' => 'evt_test_1', 'type' => 'payment_intent.succeeded'], JSON_THROW_ON_ERROR);
        $validSig = hash_hmac('sha256', $rawPayload, (string) config('app.key'));
        $decoded = $adapter->verifyWebhookPayload($rawPayload, $validSig);
        $this->assertSame('evt_test_1', $decoded['id']);

        try {
            $adapter->verifyWebhookPayload($rawPayload, 'tampered_sig');
            $this->fail('Expected RuntimeException on invalid webhook signature.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }
    }

    public function test_push_notification_job_redacts_locked_content_and_prunes_invalid_tokens(): void
    {
        $user = User::query()->create([
            'email' => 'push_fan@example.com',
            'username' => 'push_fan',
            'display_name' => 'Push Fan',
            'password' => 'StrongPass!123',
            'primary_role' => 'fan',
            'account_state' => 'active',
            'creator_review_state' => 'not_applied',
            'email_verified_at' => now()->utc(),
        ]);

        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_name' => 'Pixel 9',
            'platform' => 'android',
            'push_token' => 'invalid_expired_fcm_token',
            'last_active_at' => now()->utc(),
        ]);

        $job = new DispatchPushNotificationJob(
            userId: $user->id,
            category: 'messaging',
            title: 'New locked message',
            body: 'TOP SECRET PAID MESSAGE CONTENT',
            containsPrivateOrLockedContent: true,
            data: ['conversation_public_id' => (string) Str::ulid(), 'signed_url' => 'https://private.example/secret'],
        );

        $safe = $job->buildSafePayload();
        $this->assertStringNotContainsString('TOP SECRET', $safe['body']);
        $this->assertArrayNotHasKey('signed_url', $safe['data']);

        $job->handle();
        $this->assertNull($device->fresh()->push_token);
    }
}
