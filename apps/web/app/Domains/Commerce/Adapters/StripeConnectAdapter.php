<?php

namespace App\Domains\Commerce\Adapters;

use App\Domains\Commerce\Models\Order;
use App\Domains\Operations\Models\IntegrationConfig;
use App\Models\User;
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
     * Creates a hosted Stripe Checkout Session (production) or deterministic sandbox return URL.
     *
     * @return array{provider: string, mode: string, session_id: string, checkout_url: string}
     */
    public function createCheckoutSession(Order $order, string $successUrl, string $cancelUrl): array
    {
        $creds = $this->resolveCredentials();

        if ($creds['mode'] === 'production' && ! empty($creds['secret_key']) && class_exists(StripeClient::class)) {
            $stripe = new StripeClient($creds['secret_key']);
            $label = match ($order->product_type) {
                'subscription' => 'Creator Membership Subscription',
                'ppv_post' => 'Pay-Per-View Post Unlock',
                'locked_message' => 'Locked Message Unlock',
                'paid_send' => 'Paid Direct Message',
                default => 'Creator Platform Purchase',
            };

            $isSubscription = $order->product_type === 'subscription';
            $priceData = [
                'currency' => strtolower($order->currency),
                'unit_amount' => $order->gross_amount_minor,
                'product_data' => [
                    'name' => $label,
                ],
            ];

            $sessionParams = [
                'mode' => $isSubscription ? 'subscription' : 'payment',
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'client_reference_id' => $order->public_id,
                'metadata' => [
                    'order_public_id' => $order->public_id,
                    'product_type' => $order->product_type,
                ],
            ];

            if ($isSubscription) {
                $planVersion = \App\Domains\Subscription\Models\SubscriptionPlanVersion::query()->find($order->product_ref_id);
                $priceData['recurring'] = [
                    'interval' => $planVersion?->interval === 'weekly' ? 'week' : 'month',
                ];
                $sessionParams['subscription_data'] = [
                    'metadata' => [
                        'order_public_id' => $order->public_id,
                    ],
                ];
            }

            $sessionParams['line_items'] = [[
                'quantity' => 1,
                'price_data' => $priceData,
            ]];

            $session = $stripe->checkout->sessions->create($sessionParams, [
                'idempotency_key' => 'cs_'.$order->public_id,
            ]);

            return [
                'provider' => 'stripe_connect',
                'mode' => 'production',
                'session_id' => (string) $session->id,
                'checkout_url' => (string) $session->url,
            ];
        }

        $sandboxSessionId = 'cs_sandbox_'.strtolower(Str::random(16));

        return [
            'provider' => 'stripe_connect',
            'mode' => 'sandbox',
            'session_id' => $sandboxSessionId,
            'checkout_url' => $successUrl,
        ];
    }

    /**
     * Normalizes either a real Stripe Event payload or a sandbox canonical webhook payload.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     event_kind: 'payment_succeeded'|'dispute_created'|'ignored',
     *     event_id: string,
     *     order_public_id: string|null,
     *     provider_transaction_id: string|null,
     *     provider_dispute_id: string|null,
     *     reason_code: string|null,
     *     actual_provider_fee_minor: int|null,
     *     provider_subscription_id: string|null
     * }
     */
    public function extractCanonicalEvent(array $payload): array
    {
        // Legacy / sandbox canonical webhook payload format
        if (isset($payload['order_public_id'], $payload['event_id'], $payload['provider_transaction_id'])) {
            return [
                'event_kind' => 'payment_succeeded',
                'event_id' => (string) $payload['event_id'],
                'order_public_id' => (string) $payload['order_public_id'],
                'provider_transaction_id' => (string) $payload['provider_transaction_id'],
                'provider_dispute_id' => null,
                'reason_code' => null,
                'actual_provider_fee_minor' => isset($payload['actual_provider_fee_minor']) ? (int) $payload['actual_provider_fee_minor'] : null,
                'provider_subscription_id' => isset($payload['provider_subscription_id']) ? (string) $payload['provider_subscription_id'] : null,
            ];
        }

        $type = (string) ($payload['type'] ?? '');
        $eventId = (string) ($payload['id'] ?? ('evt_'.Str::ulid()));
        $obj = is_array($payload['data']['object'] ?? null) ? $payload['data']['object'] : [];
        $meta = is_array($obj['metadata'] ?? null) ? $obj['metadata'] : [];
        $orderPublicId = isset($meta['order_public_id'])
            ? (string) $meta['order_public_id']
            : (isset($obj['client_reference_id']) ? (string) $obj['client_reference_id'] : null);

        if (in_array($type, ['checkout.session.completed', 'payment_intent.succeeded'], true)) {
            $txId = (string) ($obj['payment_intent'] ?? $obj['id'] ?? ('tx_'.Str::ulid()));

            return [
                'event_kind' => 'payment_succeeded',
                'event_id' => $eventId,
                'order_public_id' => $orderPublicId,
                'provider_transaction_id' => $txId,
                'provider_dispute_id' => null,
                'reason_code' => null,
                'actual_provider_fee_minor' => null,
                'provider_subscription_id' => isset($obj['subscription']) ? (string) $obj['subscription'] : null,
            ];
        }

        if ($type === 'charge.dispute.created') {
            return [
                'event_kind' => 'dispute_created',
                'event_id' => $eventId,
                'order_public_id' => $orderPublicId,
                'provider_transaction_id' => isset($obj['payment_intent']) ? (string) $obj['payment_intent'] : null,
                'provider_dispute_id' => (string) ($obj['id'] ?? ('dp_'.Str::ulid())),
                'reason_code' => (string) ($obj['reason'] ?? 'general'),
                'actual_provider_fee_minor' => null,
                'provider_subscription_id' => null,
            ];
        }

        if ($type === 'invoice.paid') {
            $lines = $obj['lines']['data'] ?? [];
            $periodEnd = is_array($lines) && isset($lines[0]['period']['end']) ? (int) $lines[0]['period']['end'] : null;

            return [
                'event_kind' => 'subscription_renewed',
                'event_id' => $eventId,
                'order_public_id' => $orderPublicId,
                'provider_transaction_id' => isset($obj['payment_intent']) ? (string) $obj['payment_intent'] : (string) ($obj['id'] ?? ''),
                'provider_dispute_id' => null,
                'reason_code' => null,
                'actual_provider_fee_minor' => null,
                'provider_subscription_id' => isset($obj['subscription']) ? (string) $obj['subscription'] : null,
                'period_end_ts' => $periodEnd,
            ];
        }

        if ($type === 'invoice.payment_failed') {
            return [
                'event_kind' => 'subscription_grace',
                'event_id' => $eventId,
                'order_public_id' => $orderPublicId,
                'provider_transaction_id' => null,
                'provider_dispute_id' => null,
                'reason_code' => 'invoice_payment_failed',
                'actual_provider_fee_minor' => null,
                'provider_subscription_id' => isset($obj['subscription']) ? (string) $obj['subscription'] : null,
            ];
        }

        if ($type === 'customer.subscription.deleted') {
            return [
                'event_kind' => 'subscription_expired',
                'event_id' => $eventId,
                'order_public_id' => $orderPublicId,
                'provider_transaction_id' => null,
                'provider_dispute_id' => null,
                'reason_code' => 'subscription_deleted',
                'actual_provider_fee_minor' => null,
                'provider_subscription_id' => isset($obj['id']) ? (string) $obj['id'] : null,
            ];
        }

        if ($type === 'account.updated') {
            return [
                'event_kind' => 'connect_account_updated',
                'event_id' => $eventId,
                'order_public_id' => null,
                'provider_transaction_id' => null,
                'provider_dispute_id' => null,
                'reason_code' => null,
                'actual_provider_fee_minor' => null,
                'provider_subscription_id' => null,
                'provider_account_ref' => isset($obj['id']) ? (string) $obj['id'] : null,
                'payouts_enabled' => (bool) ($obj['payouts_enabled'] ?? false),
            ];
        }

        return [
            'event_kind' => 'ignored',
            'event_id' => $eventId,
            'order_public_id' => $orderPublicId,
            'provider_transaction_id' => null,
            'provider_dispute_id' => null,
            'reason_code' => null,
            'actual_provider_fee_minor' => null,
            'provider_subscription_id' => null,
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

    /**
     * PRD Section 15: Creates a Stripe Connect Express account for creator payouts (or sandbox stub).
     *
     * @return array{provider: string, mode: string, account_id: string, country_code: string}
     */
    public function createExpressAccount(User $creator, string $countryCode = 'US'): array
    {
        $country = strtoupper(trim($countryCode ?: 'US'));
        $creds = $this->resolveCredentials();

        if ($creds['mode'] === 'production' && ! empty($creds['secret_key']) && class_exists(StripeClient::class)) {
            $stripe = new StripeClient($creds['secret_key']);
            $account = $stripe->accounts->create([
                'type' => 'express',
                'country' => $country,
                'email' => $creator->email,
                'capabilities' => [
                    'transfers' => ['requested' => true],
                ],
                'metadata' => [
                    'creator_public_id' => $creator->public_id,
                    'username' => $creator->username,
                ],
            ], [
                'idempotency_key' => 'acct_'.$creator->public_id.'_'.$country,
            ]);

            return [
                'provider' => 'stripe_connect',
                'mode' => 'production',
                'account_id' => (string) $account->id,
                'country_code' => $country,
            ];
        }

        return [
            'provider' => 'stripe_connect',
            'mode' => 'sandbox',
            'account_id' => 'acct_sandbox_'.strtolower(substr($creator->public_id, -12)),
            'country_code' => $country,
        ];
    }

    /**
     * PRD Section 15: Generates a Stripe Connect Express onboarding redirect link (or sandbox return URL).
     *
     * @return array{mode: string, url: string, expires_at_utc: string}
     */
    public function createAccountOnboardingLink(string $accountId, string $returnUrl, string $refreshUrl): array
    {
        $creds = $this->resolveCredentials();

        if ($creds['mode'] === 'production' && ! empty($creds['secret_key']) && class_exists(StripeClient::class)) {
            $stripe = new StripeClient($creds['secret_key']);
            $link = $stripe->accountLinks->create([
                'account' => $accountId,
                'refresh_url' => $refreshUrl,
                'return_url' => $returnUrl,
                'type' => 'account_onboarding',
            ]);

            return [
                'mode' => 'production',
                'url' => (string) $link->url,
                'expires_at_utc' => now()->utc()->setTimestamp((int) $link->expires_at)->toIso8601String(),
            ];
        }

        return [
            'mode' => 'sandbox',
            'url' => $returnUrl.(str_contains($returnUrl, '?') ? '&' : '?').'connect_onboarding=sandbox_verified&account='.$accountId,
            'expires_at_utc' => now()->utc()->addMinutes(15)->toIso8601String(),
        ];
    }

    /**
     * PRD Section 15: Executes a Stripe Connect Transfer to a creator's verified Express account.
     *
     * @return array{mode: string, transfer_id: string}
     */
    public function createTransfer(
        int $amountMinor,
        string $currency,
        string $destinationAccountId,
        string $payoutPublicId,
    ): array {
        $creds = $this->resolveCredentials();

        if ($creds['mode'] === 'production' && ! empty($creds['secret_key']) && class_exists(StripeClient::class)) {
            $stripe = new StripeClient($creds['secret_key']);
            $transfer = $stripe->transfers->create([
                'amount' => $amountMinor,
                'currency' => strtolower($currency),
                'destination' => $destinationAccountId,
                'metadata' => [
                    'payout_public_id' => $payoutPublicId,
                ],
            ], [
                'idempotency_key' => 'tr_'.$payoutPublicId,
            ]);

            return [
                'mode' => 'production',
                'transfer_id' => (string) $transfer->id,
            ];
        }

        return [
            'mode' => 'sandbox',
            'transfer_id' => 'tr_sandbox_'.strtolower(Str::random(16)),
        ];
    }

    /**
     * PRD Section 14: Initiates a Stripe Refund for a settled PaymentIntent or Charge.
     *
     * @return array{mode: string, refund_id: string}
     */
    public function createRefund(
        string $paymentIntentOrChargeId,
        ?int $amountMinor,
        string $refundIdempotencyKey,
    ): array {
        $creds = $this->resolveCredentials();

        if ($creds['mode'] === 'production' && ! empty($creds['secret_key']) && class_exists(StripeClient::class)) {
            $stripe = new StripeClient($creds['secret_key']);
            $params = str_starts_with($paymentIntentOrChargeId, 'ch_')
                ? ['charge' => $paymentIntentOrChargeId]
                : ['payment_intent' => $paymentIntentOrChargeId];

            if ($amountMinor !== null && $amountMinor > 0) {
                $params['amount'] = $amountMinor;
            }

            $refund = $stripe->refunds->create($params, [
                'idempotency_key' => $refundIdempotencyKey,
            ]);

            return [
                'mode' => 'production',
                'refund_id' => (string) $refund->id,
            ];
        }

        return [
            'mode' => 'sandbox',
            'refund_id' => 're_sandbox_'.strtolower(Str::random(16)),
        ];
    }
}
