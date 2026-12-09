<?php

namespace App\Domains\Commerce\Adapters;

use App\Domains\Commerce\Models\Order;
use App\Domains\Operations\Models\IntegrationConfig;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * PRD Section 13 & 15: Production Stripe Connect Adapter with encrypted credential loading
 * from integration_configs and deterministic sandbox fallback when in sandbox mode.
 */
final class StripeConnectAdapter
{
    /**
     * @return array{mode: string, secret_key: string|null, webhook_secret: string|null}
     */
    public function resolveCredentials(): array
    {
        $cfg = IntegrationConfig::query()->where('provider_key', 'stripe')->first();
        $secretKey = null;

        if ($cfg !== null && ! empty($cfg->encrypted_secrets)) {
            try {
                $decoded = json_decode(Crypt::decryptString($cfg->encrypted_secrets), true, 512, JSON_THROW_ON_ERROR);
                $secretKey = $decoded['primary_secret'] ?? null;
            } catch (\Throwable) {
                $secretKey = null;
            }
        }

        $secretKey ??= (string) config('services.stripe.secret', env('STRIPE_SECRET', '')) ?: null;
        $webhookSecret = (string) config('services.stripe.webhook_secret', env('STRIPE_WEBHOOK_SECRET', '')) ?: null;

        return [
            'mode' => $cfg?->environment ?? 'sandbox',
            'secret_key' => $secretKey,
            'webhook_secret' => $webhookSecret,
        ];
    }

    /**
     * Creates a Stripe PaymentIntent (live) or deterministic sandbox intent payload.
     *
     * @return array{provider: string, mode: string, payment_intent_id: string, client_secret: string}
     */
    public function createPaymentIntent(Order $order): array
    {
        $creds = $this->resolveCredentials();

        if ($creds['mode'] === 'production' && ! empty($creds['secret_key']) && class_exists(StripeClient::class)) {
            $stripe = new StripeClient($creds['secret_key']);
            $intent = $stripe->paymentIntents->create([
                'amount' => $order->gross_amount_minor,
                'currency' => strtolower($order->currency),
                'metadata' => [
                    'order_public_id' => $order->public_id,
                    'product_type' => $order->product_type,
                ],
                'automatic_payment_methods' => ['enabled' => true],
            ], [
                'idempotency_key' => 'pi_'.$order->public_id,
            ]);

            return [
                'provider' => 'stripe_connect',
                'mode' => 'production',
                'payment_intent_id' => (string) $intent->id,
                'client_secret' => (string) $intent->client_secret,
            ];
        }

        $sandboxId = 'pi_sandbox_'.strtolower(Str::random(16));

        return [
            'provider' => 'stripe_connect',
            'mode' => 'sandbox',
            'payment_intent_id' => $sandboxId,
            'client_secret' => "{$sandboxId}_secret_".strtolower(Str::random(16)),
        ];
    }

    /**
     * Verifies a Stripe webhook signature using Stripe\Webhook::constructEvent in production
     * or HMAC-SHA256 in sandbox mode.
     *
     * @return array<string, mixed>
     */
    public function verifyWebhookPayload(string $rawPayload, string $signatureHeader): array
    {
        $creds = $this->resolveCredentials();

        if ($creds['mode'] === 'production' && ! empty($creds['webhook_secret']) && class_exists(Webhook::class)) {
            $event = Webhook::constructEvent($rawPayload, $signatureHeader, $creds['webhook_secret']);

            return $event->toArray();
        }

        $fallbackSecret = $creds['webhook_secret'] ?? (string) config('app.key');
        $expected = hash_hmac('sha256', $rawPayload, $fallbackSecret);
        if (! hash_equals($expected, $signatureHeader)) {
            throw new RuntimeException('INVALID_WEBHOOK_SIGNATURE');
        }

        $decoded = json_decode($rawPayload, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('INVALID_WEBHOOK_JSON');
        }

        return $decoded;
    }
}
