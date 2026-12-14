<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Commerce\Models\Order;
use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Payout\Models\PayoutRequest;
use App\Domains\Payout\Services\CreatorEarningsAndPayoutService;
use App\Domains\Subscription\Models\Subscription;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\ApiResponse;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class CommerceApiController extends Controller
{
    public function __construct(
        private readonly SubscriptionPlanAndCatalogService $planCatalog,
        private readonly CommerceCheckoutAndBillingService $commerce,
        private readonly CreatorEarningsAndPayoutService $payouts,
    ) {}

    public function creatorPlans(Request $request, string $creatorPublicId): JsonResponse
    {
        $creator = User::query()->where('public_id', $creatorPublicId)->firstOrFail();
        $store = $request->query('store');

        return ApiResponse::success(
            $this->planCatalog->activePlansForCreator($creator, is_string($store) ? $store : null)
        );
    }

    public function upsertCreatorPlan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'weekly_price_minor' => ['nullable', 'integer'],
            'monthly_price_minor' => ['nullable', 'integer'],
            'currency' => ['nullable', 'string', 'size:3'],
            'benefit_description' => ['required', 'string', 'min:10', 'max:600'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $result = $this->planCatalog->upsertCreatorPlan($creator, $validated);

        return ApiResponse::success([
            'plan_public_id' => $result['plan']->public_id,
            'active_versions' => collect($result['active_versions'])->map(fn ($v) => [
                'plan_version_public_id' => $v->public_id,
                'interval' => $v->interval,
                'version' => $v->version,
                'price' => (new Money($v->price_minor, $v->currency))->toArray(),
            ])->values(),
        ], 201);
    }

    public function createQuote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_type' => ['required', 'string', 'in:subscription,ppv_post'],
            'plan_version_public_id' => ['required_if:product_type,subscription', 'nullable', 'string'],
            'post_public_id' => ['required_if:product_type,ppv_post', 'nullable', 'string'],
            'provider' => ['nullable', 'string', 'in:stripe_connect,sandbox_web,apple_app_store,google_play'],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();

        try {
            $quote = $this->commerce->createQuote($buyer, $validated);
        } catch (RuntimeException $e) {
            if (str_starts_with($e->getMessage(), 'PROVIDER_UNAVAILABLE')) {
                return ApiResponse::error('PROVIDER_UNAVAILABLE', $e->getMessage(), 503, retryable: true);
            }
            if (str_starts_with($e->getMessage(), 'NATIVE_CATALOG_NOT_READY')) {
                return ApiResponse::error('NATIVE_CATALOG_NOT_READY', $e->getMessage(), 422, retryable: false);
            }
            throw $e;
        }

        return ApiResponse::success([
            'quote_public_id' => $quote->public_id,
            'product_type' => $quote->product_type,
            'provider' => $quote->provider,
            'gross_amount' => (new Money($quote->gross_amount_minor, $quote->currency))->toArray(),
            'tax' => (new Money($quote->tax_minor, $quote->currency))->toArray(),
            'disclosure_summary' => $quote->disclosure_summary,
            'expires_at_utc' => $quote->expires_at_utc->toIso8601String(),
        ], 201);
    }

    public function createOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'quote_public_id' => ['required', 'string'],
            'channel' => ['nullable', 'string', 'in:web,ios,android'],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();

        try {
            $order = $this->commerce->createOrderFromQuote(
                buyer: $buyer,
                quotePublicId: $validated['quote_public_id'],
                channel: $validated['channel'] ?? 'web',
            );
        } catch (RuntimeException $e) {
            if (str_starts_with($e->getMessage(), 'PROVIDER_UNAVAILABLE')) {
                return ApiResponse::error('PROVIDER_UNAVAILABLE', $e->getMessage(), 503, retryable: true);
            }
            throw $e;
        }

        return ApiResponse::success([
            'order_public_id' => $order->public_id,
            'status' => $order->status,
            'provider' => $order->provider,
            'gross_amount' => (new Money($order->gross_amount_minor, $order->currency))->toArray(),
        ], 201);
    }

    public function showOrder(Request $request, string $orderPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $order = Order::query()->where('public_id', $orderPublicId)->firstOrFail();

        if ($order->buyer_user_id !== $actor->id && $order->creator_user_id !== $actor->id) {
            return ApiResponse::error('FORBIDDEN', 'You do not have access to this order.', 403);
        }

        return ApiResponse::success([
            'order_public_id' => $order->public_id,
            'product_type' => $order->product_type,
            'channel' => $order->channel,
            'provider' => $order->provider,
            'status' => $order->status,
            'gross_amount' => (new Money($order->gross_amount_minor, $order->currency))->toArray(),
            'refunded_amount' => (new Money($order->refunded_amount_minor, $order->currency))->toArray(),
            'paid_at_utc' => $order->paid_at_utc?->toIso8601String(),
        ]);
    }

    public function verifyBilling(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_public_id' => ['required', 'string'],
            'provider_event_id' => ['required', 'string', 'max:120'],
            'provider_transaction_id' => ['required', 'string', 'max:120'],
            'receipt_data' => ['nullable', 'string', 'max:12000'],
            'actual_provider_fee_minor' => ['nullable', 'integer', 'min:0'],
            'provider_subscription_id' => ['nullable', 'string', 'max:120'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $order = Order::query()->where('public_id', $validated['order_public_id'])->firstOrFail();

        if ($order->buyer_user_id !== $actor->id) {
            return ApiResponse::error('FORBIDDEN', 'Order does not belong to current account.', 403);
        }

        try {
            $verifiedReceipt = app(\App\Domains\Commerce\Adapters\NativeStoreReceiptVerifier::class)
                ->verify($order, $validated);
        } catch (RuntimeException $e) {
            return ApiResponse::error('INVALID_STORE_RECEIPT', $e->getMessage(), 422, retryable: false);
        }

        $paid = $this->commerce->recordVerifiedPayment(
            order: $order,
            providerEventId: $validated['provider_event_id'],
            providerTransactionId: $verifiedReceipt['provider_transaction_id'],
            actualProviderFeeMinor: isset($validated['actual_provider_fee_minor']) ? (int) $validated['actual_provider_fee_minor'] : null,
            providerSubscriptionId: $verifiedReceipt['provider_subscription_id'] ?? ($validated['provider_subscription_id'] ?? null),
        );

        return ApiResponse::success([
            'order_public_id' => $paid->public_id,
            'status' => $paid->status,
            'verification_mode' => $verifiedReceipt['mode'],
            'paid_at_utc' => $paid->paid_at_utc?->toIso8601String(),
        ]);
    }

    public function restoreBilling(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'store' => ['required', 'string', 'in:apple_app_store,google_play'],
            'transactions' => ['required', 'array'],
            'transactions.*.external_product_id' => ['required', 'string'],
            'transactions.*.store_transaction_id' => ['required', 'string'],
            'transactions.*.original_transaction_id' => ['nullable', 'string'],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();
        $result = $this->commerce->restoreNativePurchases($buyer, $validated['store'], $validated['transactions']);

        if ($result['conflicts'] !== []) {
            return ApiResponse::error(
                code: 'ACCOUNT_CONFLICT',
                message: 'One or more store transactions are already linked to a different platform account. Sign in to the original account or contact support.',
                status: 409,
                retryable: false,
            );
        }

        return ApiResponse::success($result);
    }

    public function webhook(Request $request, string $provider): JsonResponse
    {
        $rawPayload = (string) $request->getContent();

        if (in_array($provider, ['stripe_connect', 'stripe'], true)) {
            $adapter = app(\App\Domains\Commerce\Adapters\StripeConnectAdapter::class);
            $sigHeader = (string) ($request->header('Stripe-Signature') ?: $request->header('X-Webhook-Signature', ''));
            if ($sigHeader === '') {
                return ApiResponse::error('FORBIDDEN', 'Missing webhook signature.', 401);
            }

            try {
                $verifiedPayload = $adapter->verifyWebhookPayload($rawPayload, $sigHeader);
            } catch (RuntimeException) {
                return ApiResponse::error('FORBIDDEN', 'Invalid webhook signature.', 401);
            }

            $canonical = $adapter->extractCanonicalEvent($verifiedPayload);

            if ($canonical['event_kind'] === 'connect_account_updated' && ! empty($canonical['provider_account_ref'])) {
                $dest = $this->commerce->handleConnectAccountUpdated(
                    providerAccountRef: (string) $canonical['provider_account_ref'],
                    payoutsEnabled: (bool) ($canonical['payouts_enabled'] ?? false),
                );

                return ApiResponse::success([
                    'event_id' => $canonical['event_id'],
                    'provider_account_ref' => $canonical['provider_account_ref'],
                    'verification_status' => $dest?->verification_status ?? 'not_found',
                ]);
            }

            if (in_array($canonical['event_kind'], ['subscription_renewed', 'subscription_grace', 'subscription_expired', 'subscription_revoked'], true) && ! empty($canonical['provider_subscription_id'])) {
                $sub = $this->commerce->processSubscriptionLifecycleEvent(
                    provider: 'stripe_connect',
                    eventId: $canonical['event_id'],
                    eventKind: $canonical['event_kind'],
                    providerSubscriptionId: (string) $canonical['provider_subscription_id'],
                    periodEndTimestamp: $canonical['period_end_ts'] ?? null,
                );

                return ApiResponse::success([
                    'event_id' => $canonical['event_id'],
                    'subscription_public_id' => $sub?->public_id,
                    'status' => $sub?->status ?? 'not_found',
                ]);
            }

            if ($canonical['event_kind'] === 'ignored' || empty($canonical['order_public_id'])) {
                return ApiResponse::success(['ignored' => true, 'event_id' => $canonical['event_id']]);
            }

            $order = Order::query()
                ->where('public_id', $canonical['order_public_id'])
                ->whereIn('provider', ['stripe_connect', 'stripe'])
                ->firstOrFail();

            if ($canonical['event_kind'] === 'dispute_created') {
                $dispute = $this->commerce->openDispute(
                    order: $order,
                    providerDisputeId: (string) $canonical['provider_dispute_id'],
                    reasonCode: (string) ($canonical['reason_code'] ?? 'general'),
                );

                return ApiResponse::success([
                    'order_public_id' => $order->public_id,
                    'dispute_public_id' => $dispute->public_id,
                    'status' => 'disputed',
                ]);
            }

            $paid = $this->commerce->recordVerifiedPayment(
                order: $order,
                providerEventId: $canonical['event_id'],
                providerTransactionId: (string) $canonical['provider_transaction_id'],
                actualProviderFeeMinor: $canonical['actual_provider_fee_minor'],
                providerSubscriptionId: $canonical['provider_subscription_id'],
            );

            return ApiResponse::success(['order_public_id' => $paid->public_id, 'status' => $paid->status]);
        }

        $signature = (string) $request->header('X-Webhook-Signature', '');
        $secret = (string) config('app.key');
        $expected = hash_hmac('sha256', $rawPayload, $secret);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            return ApiResponse::error('FORBIDDEN', 'Invalid webhook signature.', 401);
        }

        // Apple App Store Server Notifications v2 (signedPayload JWS) & Google Play RTDN (Pub/Sub base64)
        $rawJson = $request->all();
        $storeVerifier = app(\App\Domains\Commerce\Adapters\NativeStoreReceiptVerifier::class);
        $lifecycleEvent = match ($provider) {
            'apple_app_store' => $storeVerifier->parseAppleServerNotificationV2($rawJson),
            'google_play' => $storeVerifier->parseGooglePlayRtdn($rawJson),
            default => null,
        };

        if ($lifecycleEvent !== null) {
            if ($lifecycleEvent['event_kind'] === 'ignored') {
                return ApiResponse::success(['ignored' => true, 'event_id' => $lifecycleEvent['event_id']]);
            }

            $sub = $this->commerce->processSubscriptionLifecycleEvent(
                provider: $provider,
                eventId: $lifecycleEvent['event_id'],
                eventKind: $lifecycleEvent['event_kind'],
                providerSubscriptionId: $lifecycleEvent['provider_subscription_id'],
                periodEndTimestamp: $lifecycleEvent['period_end_ts'],
            );

            return ApiResponse::success([
                'event_id' => $lifecycleEvent['event_id'],
                'subscription_public_id' => $sub?->public_id,
                'status' => $sub?->status ?? 'not_found',
            ]);
        }

        $validated = $request->validate([
            'event_id' => ['required', 'string', 'max:120'],
            'order_public_id' => ['required', 'string'],
            'provider_transaction_id' => ['required', 'string', 'max:120'],
            'actual_provider_fee_minor' => ['nullable', 'integer', 'min:0'],
            'provider_subscription_id' => ['nullable', 'string', 'max:120'],
        ]);

        $order = Order::query()
            ->where('public_id', $validated['order_public_id'])
            ->where('provider', $provider)
            ->firstOrFail();

        $paid = $this->commerce->recordVerifiedPayment(
            order: $order,
            providerEventId: $validated['event_id'],
            providerTransactionId: $validated['provider_transaction_id'],
            actualProviderFeeMinor: isset($validated['actual_provider_fee_minor']) ? (int) $validated['actual_provider_fee_minor'] : null,
            providerSubscriptionId: $validated['provider_subscription_id'] ?? null,
        );

        return ApiResponse::success(['order_public_id' => $paid->public_id, 'status' => $paid->status]);
    }

    public function subscriptions(Request $request): JsonResponse
    {
        /** @var User $fan */
        $fan = $request->user();
        $subs = Subscription::query()
            ->with(['creator', 'planVersion'])
            ->where('fan_user_id', $fan->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (Subscription $s) => [
                'public_id' => $s->public_id,
                'creator_username' => $s->creator->username,
                'creator_display_name' => $s->creator->display_name,
                'interval' => $s->planVersion->interval,
                'price' => (new Money($s->planVersion->price_minor, $s->planVersion->currency))->toArray(),
                'status' => $s->status,
                'cancel_at_period_end' => $s->cancel_at_period_end,
                'paid_through_at_utc' => $s->paid_through_at_utc->toIso8601String(),
                'provider' => $s->provider,
            ]);

        return ApiResponse::success($subs);
    }

    public function cancelSubscription(Request $request, string $subscriptionPublicId): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $sub = Subscription::query()->where('public_id', $subscriptionPublicId)->firstOrFail();
        $updated = $this->commerce->cancelSubscriptionAtPeriodEnd($actor, $sub);

        return ApiResponse::success([
            'public_id' => $updated->public_id,
            'status' => $updated->status,
            'cancel_at_period_end' => $updated->cancel_at_period_end,
            'paid_through_at_utc' => $updated->paid_through_at_utc->toIso8601String(),
        ]);
    }

    public function creatorEarnings(Request $request): JsonResponse
    {
        /** @var User $creator */
        $creator = $request->user();
        abort_unless($creator->isApprovedCreator(), 403);

        $currency = strtoupper((string) $request->query('currency', 'USD'));

        return ApiResponse::success($this->payouts->earningsSummary($creator, $currency));
    }

    public function creatorPayouts(Request $request): JsonResponse
    {
        /** @var User $creator */
        $creator = $request->user();
        abort_unless($creator->isApprovedCreator(), 403);

        $list = PayoutRequest::query()
            ->with('destination')
            ->where('creator_user_id', $creator->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (PayoutRequest $p) => [
                'public_id' => $p->public_id,
                'amount' => (new Money($p->amount_minor, $p->currency))->toArray(),
                'status' => $p->status,
                'masked_destination' => $p->destination?->masked_label,
                'requested_at_utc' => $p->requested_at_utc->toIso8601String(),
                'paid_at_utc' => $p->paid_at_utc?->toIso8601String(),
            ]);

        return ApiResponse::success($list);
    }

    public function requestPayout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:100'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $payout = $this->payouts->requestWithdrawal(
            creator: $creator,
            amountMinor: (int) $validated['amount_minor'],
            currency: $validated['currency'] ?? 'USD',
        );

        return ApiResponse::success([
            'payout_public_id' => $payout->public_id,
            'status' => $payout->status,
            'amount' => (new Money($payout->amount_minor, $payout->currency))->toArray(),
        ], 201);
    }
}
