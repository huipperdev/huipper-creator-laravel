<?php

namespace App\Domains\Commerce\Services;

use App\Domains\Commerce\Models\Order;
use App\Domains\Commerce\Models\PaymentGateway;
use App\Domains\Commerce\Models\ProviderProductMapping;
use App\Domains\Commerce\Models\Quote;
use App\Domains\Configuration\Models\PlatformSetting;
use App\Domains\Content\Models\Post;
use App\Domains\Ledger\Models\Dispute;
use App\Domains\Ledger\Models\Refund;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\Messaging\Models\Message;
use App\Domains\Operations\Services\PluginRuntimeRegistry;
use App\Domains\Referral\Services\ReferralProgramService;
use App\Domains\Subscription\Models\Entitlement;
use App\Domains\Subscription\Models\Subscription;
use App\Domains\Subscription\Models\SubscriptionPlanVersion;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use App\Support\Outbox\OutboxRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * PRD Sections 12, 13, 14:
 * Server-authoritative quotes, orders, webhook deduplication, native billing verification/restore,
 * balanced double-entry ledger capture, refunds, and disputes.
 */
final readonly class CommerceCheckoutAndBillingService
{
    public function __construct(
        private LedgerService $ledger,
        private ContentEntitlementService $entitlementService,
        private AuditLogger $auditLogger,
        private OutboxRecorder $outboxRecorder,
    ) {}

    public function ensureDefaultGateways(): void
    {
        $defaults = [
            ['code' => 'stripe_connect', 'display_name' => 'Stripe Connect (Web)', 'channel' => 'web'],
            ['code' => 'sandbox_web', 'display_name' => 'Sandbox Web Checkout', 'channel' => 'web'],
            ['code' => 'apple_app_store', 'display_name' => 'Apple StoreKit 2 (iOS)', 'channel' => 'ios'],
            ['code' => 'google_play', 'display_name' => 'Google Play Billing (Android)', 'channel' => 'android'],
        ];

        foreach ($defaults as $g) {
            PaymentGateway::query()->firstOrCreate(
                ['code' => $g['code']],
                [
                    'display_name' => $g['display_name'],
                    'channel' => $g['channel'],
                    'mode' => 'sandbox',
                    'enabled' => true,
                    'webhook_ready' => true,
                    'supported_currencies' => ['USD'],
                ]
            );
        }
    }

    /**
     * PRD PAY-01 & ROLE-02: Creates a server-authoritative quote from DB prices & rules.
     *
     * @param  array<string, mixed>  $input
     */
    public function createQuote(User $buyer, array $input): Quote
    {
        $this->ensureDefaultGateways();

        if (! $buyer->isOperational() || $buyer->isRestrictedFor('purchases')) {
            throw new AuthorizationException('Account is not permitted to make purchases.');
        }

        $provider = (string) ($input['provider'] ?? 'stripe_connect');
        if ($provider === 'stripe_connect' && ! app(PluginRuntimeRegistry::class)->isEnabled('stripe-connect-pro')) {
            throw new RuntimeException('PROVIDER_UNAVAILABLE: Stripe Connect plugin is currently disabled by administrator.');
        }
        $gateway = PaymentGateway::query()->where('code', $provider)->first();
        if ($gateway === null || ! $gateway->enabled) {
            // PRD ADM-03 & INT-11: Disabling a gateway blocks new checkouts cleanly
            throw new RuntimeException('PROVIDER_UNAVAILABLE: Selected payment gateway is currently disabled for new checkouts.');
        }

        $productType = (string) $input['product_type']; // subscription | ppv_post
        $defaults = (array) (PlatformSetting::query()->where('setting_key', 'commerce.defaults')->value('setting_value') ?? []);
        $commissionBps = (int) ($defaults['platform_commission_bps'] ?? 2000);

        $creator = null;
        $productRefId = 0;
        $planVersionId = null;
        $grossMinor = 0;
        $currency = 'USD';
        $disclosure = '';

        if ($productType === 'subscription') {
            $planVersion = SubscriptionPlanVersion::query()
                ->where('public_id', (string) $input['plan_version_public_id'])
                ->where('status', 'active')
                ->firstOrFail();

            $creator = User::query()->findOrFail($planVersion->creator_user_id);
            $productRefId = $planVersion->id;
            $planVersionId = $planVersion->id;
            $grossMinor = $planVersion->price_minor;
            $currency = $planVersion->currency;

            // PRD SUB-03: Check existing effective subscription before starting a new purchase
            $alreadyActive = Subscription::query()
                ->where('fan_user_id', $buyer->id)
                ->where('creator_user_id', $creator->id)
                ->whereIn('status', ['pending', 'active', 'grace', 'past_due', 'canceled_at_period_end'])
                ->exists();
            if ($alreadyActive) {
                throw ValidationException::withMessages([
                    'plan_version_public_id' => ['You already have an active or pending subscription to this creator.'],
                ]);
            }

            // PRD Section 13 & INT-14: Native store purchase requires ready product mapping
            if (in_array($provider, ['apple_app_store', 'google_play'], true)) {
                $ppmType = $planVersion->interval === 'weekly' ? 'subscription_weekly' : 'subscription_monthly';
                $mapping = ProviderProductMapping::query()
                    ->where('store', $provider)
                    ->where('product_type', $ppmType)
                    ->where('product_ref_id', $planVersion->id)
                    ->first();

                if ($mapping === null || $mapping->readiness_state !== 'ready') {
                    throw new RuntimeException('NATIVE_CATALOG_NOT_READY: Native store product is not ready for purchase.');
                }
                $grossMinor = $mapping->storefront_price_minor;
                $currency = $mapping->storefront_currency;
            }

            $formatted = (new Money($grossMinor, $currency))->formatted();
            $disclosure = "Recurring {$planVersion->interval} subscription to @{$creator->username} at {$formatted}/{$planVersion->interval}. Includes subscriber-only posts and stories. Pay-per-view posts and locked messages remain separately priced. Cancel anytime through your billing provider before renewal.";
        } elseif ($productType === 'ppv_post') {
            $post = Post::query()->where('public_id', (string) $input['post_public_id'])->firstOrFail();
            if ($post->state !== 'published' || $post->access_mode !== 'ppv' || $post->ppv_price_minor === null) {
                throw ValidationException::withMessages(['post_public_id' => ['This post is not available for PPV purchase.']]);
            }
            $creator = User::query()->findOrFail($post->creator_user_id);
            if ($this->entitlementService->hasPpvPostGrant($buyer, $post)) {
                throw ValidationException::withMessages(['post_public_id' => ['You already own this pay-per-view post.']]);
            }

            $productRefId = $post->id;
            $grossMinor = $post->ppv_price_minor;
            $currency = $post->ppv_currency;
            $formatted = (new Money($grossMinor, $currency))->formatted();
            $disclosure = "One-time purchase of post {$post->public_id} from @{$creator->username} for {$formatted}. Non-recurring; remains accessible while available and unrefunded.";
        } elseif ($productType === 'locked_message') {
            $message = Message::query()->where('public_id', (string) $input['message_public_id'])->firstOrFail();
            $conversation = $message->conversation()->firstOrFail();
            if (! $message->is_locked || $message->unlock_price_minor === null || $conversation->fan_user_id !== $buyer->id) {
                throw ValidationException::withMessages(['message_public_id' => ['This message is not available for paid unlock.']]);
            }
            $creator = User::query()->findOrFail($conversation->creator_user_id);
            $productRefId = $message->id;
            $grossMinor = $message->unlock_price_minor;
            $currency = $message->unlock_currency ?: 'USD';
            $formatted = (new Money($grossMinor, $currency))->formatted();
            $disclosure = "One-time unlock of locked message {$message->public_id} from @{$creator->username} for {$formatted}. Non-recurring.";
        } elseif ($productType === 'paid_send') {
            $message = Message::query()->where('public_id', (string) $input['message_public_id'])->firstOrFail();
            $conversation = $message->conversation()->firstOrFail();
            if ($message->message_type !== 'paid_fan_message' || $message->unlock_price_minor === null || $conversation->fan_user_id !== $buyer->id) {
                throw ValidationException::withMessages(['message_public_id' => ['This message is not eligible for pay-to-send checkout.']]);
            }
            $creator = User::query()->findOrFail($conversation->creator_user_id);
            $productRefId = $message->id;
            $grossMinor = $message->unlock_price_minor;
            $currency = $message->unlock_currency ?: 'USD';
            $formatted = (new Money($grossMinor, $currency))->formatted();
            $disclosure = "One-time pay-to-send message to @{$creator->username} for {$formatted}. Paying to send delivers your message but does not guarantee a creator reply.";
        } else {
            throw ValidationException::withMessages(['product_type' => ['Unsupported product_type.']]);
        }

        // PRD ROLE-04 & Section 08: No self-purchase, no purchasing from blocked or unapproved creator
        if ($buyer->id === $creator->id) {
            throw new AuthorizationException('Creators cannot purchase their own products.');
        }
        if (! $creator->isApprovedCreator() || $this->entitlementService->isBlockedBetween($buyer, $creator->id)) {
            throw new AuthorizationException('Creator is unavailable for commerce.');
        }

        // Provisional provider fee estimate (e.g. 2.9% + 30c for web, 15% for native store)
        $estFeeMinor = in_array($provider, ['apple_app_store', 'google_play'], true)
            ? (new Money($grossMinor, $currency))->percentageOfBasisPoints(1500)->amountMinor
            : ((new Money($grossMinor, $currency))->percentageOfBasisPoints(290)->amountMinor + 30);

        return Quote::query()->create([
            'buyer_user_id' => $buyer->id,
            'creator_user_id' => $creator->id,
            'product_type' => $productType,
            'product_ref_id' => $productRefId,
            'plan_version_id' => $planVersionId,
            'provider' => $provider,
            'currency' => $currency,
            'gross_amount_minor' => $grossMinor,
            'tax_minor' => 0,
            'estimated_provider_fee_minor' => min($estFeeMinor, $grossMinor),
            'commission_bps' => $commissionBps,
            'disclosure_summary' => $disclosure,
            'expires_at_utc' => now()->utc()->addMinutes(15),
        ]);
    }

    public function createOrderFromQuote(User $buyer, string $quotePublicId, string $channel = 'web'): Order
    {
        return DB::transaction(function () use ($buyer, $quotePublicId, $channel): Order {
            $quote = Quote::query()->where('public_id', $quotePublicId)->lockForUpdate()->firstOrFail();
            if ($quote->buyer_user_id !== $buyer->id) {
                throw new AuthorizationException('You do not own this quote.');
            }
            if ($quote->consumed_at_utc !== null || $quote->expires_at_utc->isPast()) {
                throw ValidationException::withMessages(['quote_public_id' => ['Quote has expired or was already used.']]);
            }

            $gateway = PaymentGateway::query()->where('code', $quote->provider)->first();
            if ($gateway === null || ! $gateway->enabled) {
                throw new RuntimeException('PROVIDER_UNAVAILABLE: Payment gateway is currently disabled.');
            }

            $quote->update(['consumed_at_utc' => now()->utc()]);

            $order = Order::query()->create([
                'quote_id' => $quote->id,
                'buyer_user_id' => $quote->buyer_user_id,
                'creator_user_id' => $quote->creator_user_id,
                'product_type' => $quote->product_type,
                'product_ref_id' => $quote->product_ref_id,
                'channel' => in_array($channel, ['web', 'ios', 'android'], true) ? $channel : 'web',
                'provider' => $quote->provider,
                'environment' => $gateway->mode,
                'currency' => $quote->currency,
                'gross_amount_minor' => $quote->gross_amount_minor,
                'tax_minor' => $quote->tax_minor,
                'provider_fee_minor' => $quote->estimated_provider_fee_minor,
                'commission_bps_snapshot' => $quote->commission_bps,
                'status' => 'payment_pending',
            ]);

            DB::table('payment_attempts')->insert([
                'public_id' => (string) Str::ulid(),
                'order_id' => $order->id,
                'provider' => $order->provider,
                'status' => 'initiated',
                'created_at' => now()->utc(),
                'updated_at' => now()->utc(),
            ]);

            return $order;
        });
    }

    /**
     * PRD Section 14 (Entitlement & Ledger Transaction) & INT-01 (Webhook Replay):
     * Atomically deduplicates provider event, posts balanced double-entry journal, grants entitlement, and writes outbox.
     */
    public function recordVerifiedPayment(
        Order $order,
        string $providerEventId,
        string $providerTransactionId,
        ?int $actualProviderFeeMinor = null,
        ?string $providerSubscriptionId = null,
    ): Order {
        return DB::transaction(function () use (
            $order,
            $providerEventId,
            $providerTransactionId,
            $actualProviderFeeMinor,
            $providerSubscriptionId
        ): Order {
            // 1. Deduplicate webhook event atomically (INT-01)
            $insertedEvent = DB::table('provider_webhook_events')->insertOrIgnore([
                'provider' => $order->provider,
                'environment' => $order->environment,
                'provider_event_id' => $providerEventId,
                'event_type' => 'payment.verified',
                'payload' => json_encode([
                    'order_public_id' => $order->public_id,
                    'provider_transaction_id' => $providerTransactionId,
                ]),
                'processing_status' => 'received',
                'received_at_utc' => now()->utc(),
            ]);

            $lockedOrder = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($insertedEvent === 0 || $lockedOrder->status === 'paid') {
                return $lockedOrder;
            }

            // 2. Exact minor-unit commission & creator net conservation (PRD Section 14)
            $gross = new Money($lockedOrder->gross_amount_minor, $lockedOrder->currency);
            $tax = new Money($lockedOrder->tax_minor, $lockedOrder->currency);
            $feeMinor = $actualProviderFeeMinor ?? $lockedOrder->provider_fee_minor;
            $fee = new Money(min($feeMinor, $gross->amountMinor - $tax->amountMinor), $lockedOrder->currency);

            $netEligible = $gross->subtract($tax)->subtract($fee);
            $platformCommission = $netEligible->percentageOfBasisPoints($lockedOrder->commission_bps_snapshot);
            $creatorNet = $netEligible->subtract($platformCommission);
            $clearingNet = $gross->subtract($fee);

            // 3. Append balanced double-entry journal entry (Debits === Credits === Net Provider Settlement)
            $this->ledger->postBalancedEntry(
                currency: $lockedOrder->currency,
                entryType: 'payment_capture',
                referenceType: 'order',
                referenceId: $lockedOrder->id,
                description: "Verified {$lockedOrder->product_type} order {$lockedOrder->public_id}",
                lines: [
                    ['account_code' => 'provider_clearing', 'owner_user_id' => null, 'debit_minor' => $clearingNet->amountMinor],
                    ['account_code' => 'tax_payable', 'owner_user_id' => null, 'credit_minor' => $tax->amountMinor],
                    ['account_code' => 'platform_revenue', 'owner_user_id' => null, 'credit_minor' => $platformCommission->amountMinor],
                    ['account_code' => 'creator_pending_liability', 'owner_user_id' => $lockedOrder->creator_user_id, 'credit_minor' => $creatorNet->amountMinor],
                ],
                correlationId: $providerEventId,
            );

            $defaults = (array) (PlatformSetting::query()->where('setting_key', 'commerce.defaults')->value('setting_value') ?? []);
            $holdDays = (int) ($defaults['settlement_hold_days'] ?? 7);
            $now = now()->utc();

            $lockedOrder->update([
                'provider_transaction_id' => $providerTransactionId,
                'provider_fee_minor' => $fee->amountMinor,
                'platform_commission_minor' => $platformCommission->amountMinor,
                'creator_net_minor' => $creatorNet->amountMinor,
                'status' => 'paid',
                'paid_at_utc' => $now,
                'settlement_available_at_utc' => $now->copy()->addDays($holdDays),
            ]);

            // 4. Grant authoritative entitlement (and upsert subscription contract)
            if ($lockedOrder->product_type === 'subscription') {
                $planVersion = SubscriptionPlanVersion::query()->findOrFail($lockedOrder->product_ref_id);
                $periodEnd = $planVersion->interval === 'weekly'
                    ? $now->copy()->addWeek()
                    : $now->copy()->addMonth();

                $subId = $providerSubscriptionId ?? ('sub_'.$lockedOrder->public_id);
                $subscription = Subscription::query()->updateOrCreate(
                    [
                        'provider' => $lockedOrder->provider,
                        'environment' => $lockedOrder->environment,
                        'provider_subscription_id' => $subId,
                    ],
                    [
                        'fan_user_id' => $lockedOrder->buyer_user_id,
                        'creator_user_id' => $lockedOrder->creator_user_id,
                        'plan_version_id' => $planVersion->id,
                        'channel' => $lockedOrder->channel,
                        'provider_native_status' => 'active',
                        'status' => 'active',
                        'current_period_start_utc' => $now,
                        'current_period_end_utc' => $periodEnd,
                        'paid_through_at_utc' => $periodEnd,
                        'cancel_at_period_end' => false,
                    ]
                );

                Entitlement::query()->updateOrCreate(
                    [
                        'source_provider' => $lockedOrder->provider,
                        'source_transaction_ref' => $subId,
                        'scope_type' => 'creator',
                        'scope_id' => $lockedOrder->creator_user_id,
                    ],
                    [
                        'user_id' => $lockedOrder->buyer_user_id,
                        'creator_user_id' => $lockedOrder->creator_user_id,
                        'grant_type' => 'subscription',
                        'status' => 'active',
                        'starts_at_utc' => $now,
                        'expires_at_utc' => $periodEnd,
                    ]
                );

                $buyerModel = User::query()->find($lockedOrder->buyer_user_id);
                if ($buyerModel !== null) {
                    $bonusDays = app(ReferralProgramService::class)->redeemBonusAccessDays($buyerModel, $subscription);
                    if ($bonusDays > 0) {
                        $subscription->refresh();
                        $periodEnd = $subscription->paid_through_at_utc ?? $periodEnd;
                    }
                }

                $this->outboxRecorder->record(
                    eventType: 'SubscriptionChanged',
                    aggregateType: 'subscription',
                    aggregatePublicId: $subscription->public_id,
                    payload: [
                        'subscription_public_id' => $subscription->public_id,
                        'status' => $subscription->status,
                        'paid_through_at_utc' => $periodEnd->toIso8601String(),
                    ],
                );
            } elseif ($lockedOrder->product_type === 'ppv_post') {
                Post::query()->where('id', $lockedOrder->product_ref_id)->update(['has_purchases' => true]);

                Entitlement::query()->firstOrCreate(
                    [
                        'source_provider' => $lockedOrder->provider,
                        'source_transaction_ref' => $providerTransactionId,
                        'scope_type' => 'post',
                        'scope_id' => $lockedOrder->product_ref_id,
                    ],
                    [
                        'user_id' => $lockedOrder->buyer_user_id,
                        'creator_user_id' => $lockedOrder->creator_user_id,
                        'grant_type' => 'ppv_post',
                        'status' => 'active',
                        'starts_at_utc' => $now,
                    ]
                );
            }

            DB::table('provider_webhook_events')
                ->where('provider', $lockedOrder->provider)
                ->where('environment', $lockedOrder->environment)
                ->where('provider_event_id', $providerEventId)
                ->update(['processing_status' => 'processed', 'processed_at_utc' => now()->utc()]);

            $this->outboxRecorder->record(
                eventType: 'PaymentVerified',
                aggregateType: 'order',
                aggregatePublicId: $lockedOrder->public_id,
                payload: [
                    'order_public_id' => $lockedOrder->public_id,
                    'gross_amount_minor' => $lockedOrder->gross_amount_minor,
                    'currency' => $lockedOrder->currency,
                ],
            );

            // Evaluate P0 Referral qualifying purchase (PRD Section 18)
            app(ReferralProgramService::class)->evaluateQualifyingPurchase($lockedOrder);

            return $lockedOrder->fresh() ?? $lockedOrder;
        });
    }

    /**
     * PRD Section 12 & 13: Reconciles native StoreKit / Play Billing transactions & blocks cross-account hijacking.
     *
     * @param  list<array{external_product_id: string, store_transaction_id: string, original_transaction_id?: string}>  $transactions
     * @return array{restored_count: int, conflicts: list<string>}
     */
    public function restoreNativePurchases(User $buyer, string $store, array $transactions): array
    {
        if (! in_array($store, ['apple_app_store', 'google_play'], true)) {
            throw ValidationException::withMessages(['store' => ['Store must be apple_app_store or google_play.']]);
        }

        $restoredCount = 0;
        $conflicts = [];

        foreach ($transactions as $tx) {
            $storeTxId = trim((string) ($tx['original_transaction_id'] ?? $tx['store_transaction_id']));
            if ($storeTxId === '') {
                continue;
            }

            // Check if this store transaction is already bound to another user account!
            $existingOrder = Order::query()
                ->where('provider', $store)
                ->where('provider_transaction_id', $storeTxId)
                ->first();

            if ($existingOrder !== null && $existingOrder->buyer_user_id !== $buyer->id) {
                // PRD Section 12: Account-recovery conflict WITHOUT exposing the other user's identity
                $conflicts[] = $storeTxId;
                continue;
            }

            if ($existingOrder !== null && $existingOrder->status === 'paid') {
                $restoredCount++;
            }
        }

        return [
            'restored_count' => $restoredCount,
            'conflicts' => $conflicts,
        ];
    }

    /**
     * PRD Section 12: Cancellation stops renewal while preserving already-paid access through paid_through_at_utc.
     */
    public function cancelSubscriptionAtPeriodEnd(User $actor, Subscription $subscription): Subscription
    {
        if ($subscription->fan_user_id !== $actor->id && ! $actor->hasStaffCapability('finance')) {
            throw new AuthorizationException('You do not have permission to cancel this subscription.');
        }

        if (in_array($subscription->status, ['expired', 'revoked'], true)) {
            return $subscription;
        }

        $subscription->update([
            'cancel_at_period_end' => true,
            'canceled_at_utc' => now()->utc(),
            'status' => 'canceled_at_period_end',
        ]);

        $this->auditLogger->record(
            actor: $actor,
            action: 'subscription.canceled_at_period_end',
            targetType: 'subscription',
            targetPublicId: $subscription->public_id,
            reason: 'Renewal canceled; paid access preserved through current period end',
        );

        return $subscription->fresh() ?? $subscription;
    }

    /**
     * PRD Section 14: Verified full or partial refund with balanced reversing journal entries & scoped entitlement update.
     */
    public function processConfirmedRefund(
        User $admin,
        Order $order,
        int $refundAmountMinor,
        string $reason,
        bool $revokeEntitlement = true,
    ): Refund {
        if (! $admin->hasStaffCapability('finance')) {
            throw new AuthorizationException('Staff finance capability is required to issue refunds.');
        }

        return DB::transaction(function () use ($admin, $order, $refundAmountMinor, $reason, $revokeEntitlement): Refund {
            $lockedOrder = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($lockedOrder->status, ['paid', 'partially_refunded'], true)) {
                throw ValidationException::withMessages(['order' => ['Order is not eligible for refund.']]);
            }

            $remaining = $lockedOrder->gross_amount_minor - $lockedOrder->refunded_amount_minor;
            if ($refundAmountMinor <= 0 || $refundAmountMinor > $remaining) {
                throw ValidationException::withMessages([
                    'amount_minor' => ["Refund amount must be between 1 and remaining {$remaining} minor units."],
                ]);
            }

            $providerRefundId = 're_'.strtolower(Str::random(18));
            if ($lockedOrder->provider === 'stripe_connect' && ! empty($lockedOrder->provider_transaction_id)) {
                $refundResult = app(\App\Domains\Commerce\Adapters\StripeConnectAdapter::class)->createRefund(
                    paymentIntentOrChargeId: (string) $lockedOrder->provider_transaction_id,
                    amountMinor: $refundAmountMinor,
                    refundIdempotencyKey: 'ref_'.$lockedOrder->public_id.'_'.$refundAmountMinor.'_'.($lockedOrder->refunded_amount_minor),
                );
                $providerRefundId = $refundResult['refund_id'];
            }

            $refund = Refund::query()->create([
                'order_id' => $lockedOrder->id,
                'provider' => $lockedOrder->provider,
                'provider_refund_id' => $providerRefundId,
                'amount_minor' => $refundAmountMinor,
                'currency' => $lockedOrder->currency,
                'status' => 'confirmed',
                'reason' => trim($reason),
                'revokes_entitlement' => $revokeEntitlement,
                'initiated_by_user_id' => $admin->id,
                'confirmed_at_utc' => now()->utc(),
            ]);

            // Proportional reversal across creator liability & platform revenue so debits === credits === refundAmountMinor
            $ratioBps = (int) round(($refundAmountMinor / max(1, $lockedOrder->gross_amount_minor)) * 10_000);
            $creatorReversal = min(
                $refundAmountMinor,
                (new Money($lockedOrder->creator_net_minor, $lockedOrder->currency))->percentageOfBasisPoints(min(10_000, $ratioBps))->amountMinor
            );
            $platformReversal = $refundAmountMinor - $creatorReversal;

            // Debit pending liability if unsettled, otherwise available liability (can go negative as recovery/reserve balance per Section 14)
            $creatorAccount = $lockedOrder->settled_at_utc === null
                ? 'creator_pending_liability'
                : 'creator_available_liability';

            $this->ledger->postBalancedEntry(
                currency: $lockedOrder->currency,
                entryType: 'refund',
                referenceType: 'refund',
                referenceId: $refund->id,
                description: "Refund {$refund->public_id} for order {$lockedOrder->public_id}: {$reason}",
                lines: [
                    ['account_code' => $creatorAccount, 'owner_user_id' => $lockedOrder->creator_user_id, 'debit_minor' => $creatorReversal],
                    ['account_code' => 'platform_revenue', 'owner_user_id' => null, 'debit_minor' => $platformReversal],
                    ['account_code' => 'provider_clearing', 'owner_user_id' => null, 'credit_minor' => $refundAmountMinor],
                ],
                actor: $admin,
            );

            $newRefundedTotal = $lockedOrder->refunded_amount_minor + $refundAmountMinor;
            $isFullRefund = $newRefundedTotal >= $lockedOrder->gross_amount_minor;

            $lockedOrder->update([
                'refunded_amount_minor' => $newRefundedTotal,
                'status' => $isFullRefund ? 'refunded' : 'partially_refunded',
            ]);

            // Revoke ONLY the specific refunded scope (preserving independent PPV grants when a subscription is refunded!)
            if ($revokeEntitlement && $isFullRefund) {
                if ($lockedOrder->product_type === 'ppv_post') {
                    Entitlement::query()
                        ->where('user_id', $lockedOrder->buyer_user_id)
                        ->where('scope_type', 'post')
                        ->where('scope_id', $lockedOrder->product_ref_id)
                        ->update([
                            'status' => 'refunded',
                            'revoked_at_utc' => now()->utc(),
                            'revoke_reason' => $reason,
                        ]);
                } elseif ($lockedOrder->product_type === 'subscription') {
                    Entitlement::query()
                        ->where('user_id', $lockedOrder->buyer_user_id)
                        ->where('creator_user_id', $lockedOrder->creator_user_id)
                        ->where('grant_type', 'subscription')
                        ->whereIn('status', ['active', 'grace'])
                        ->update([
                            'status' => 'refunded',
                            'revoked_at_utc' => now()->utc(),
                            'revoke_reason' => $reason,
                        ]);

                    Subscription::query()
                        ->where('fan_user_id', $lockedOrder->buyer_user_id)
                        ->where('creator_user_id', $lockedOrder->creator_user_id)
                        ->whereIn('status', ['active', 'grace', 'canceled_at_period_end'])
                        ->update(['status' => 'revoked']);
                }

                $this->outboxRecorder->record(
                    eventType: 'EntitlementRevoked',
                    aggregateType: 'order',
                    aggregatePublicId: $lockedOrder->public_id,
                    payload: ['order_public_id' => $lockedOrder->public_id, 'reason' => $reason],
                    actorPublicId: $admin->public_id,
                );
            }

            // Reverse referral qualification & reward if this order qualified a referral (PRD Section 18)
            app(ReferralProgramService::class)->reverseForRefundedOrder($lockedOrder, $reason);

            $this->auditLogger->record(
                actor: $admin,
                action: 'finance.refund_confirmed',
                targetType: 'order',
                targetPublicId: $lockedOrder->public_id,
                reason: $reason,
                afterState: ['refund_public_id' => $refund->public_id, 'amount_minor' => $refundAmountMinor],
            );

            return $refund;
        });
    }

    /**
     * PRD Section 14: Disputes freeze unsettled creator earnings into creator_reserve_liability.
     */
    public function openDispute(Order $order, string $providerDisputeId, string $reasonCode): Dispute
    {
        return DB::transaction(function () use ($order, $providerDisputeId, $reasonCode): Dispute {
            $lockedOrder = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();

            $dispute = Dispute::query()->create([
                'order_id' => $lockedOrder->id,
                'provider' => $lockedOrder->provider,
                'provider_dispute_id' => $providerDisputeId,
                'amount_minor' => $lockedOrder->gross_amount_minor,
                'currency' => $lockedOrder->currency,
                'status' => 'open',
                'reason_code' => $reasonCode,
                'evidence_due_at_utc' => now()->utc()->addDays(7),
            ]);

            $sourceAccount = $lockedOrder->settled_at_utc === null
                ? 'creator_pending_liability'
                : 'creator_available_liability';

            if ($lockedOrder->creator_net_minor > 0) {
                $this->ledger->postBalancedEntry(
                    currency: $lockedOrder->currency,
                    entryType: 'dispute_hold',
                    referenceType: 'dispute',
                    referenceId: $dispute->id,
                    description: "Freeze creator earnings for dispute {$providerDisputeId}",
                    lines: [
                        ['account_code' => $sourceAccount, 'owner_user_id' => $lockedOrder->creator_user_id, 'debit_minor' => $lockedOrder->creator_net_minor],
                        ['account_code' => 'creator_reserve_liability', 'owner_user_id' => $lockedOrder->creator_user_id, 'credit_minor' => $lockedOrder->creator_net_minor],
                    ],
                );
            }

            $lockedOrder->update(['status' => 'disputed']);

            return $dispute;
        });
    }

    /**
     * PRD Section 14 & 23: Resolves an open chargeback/dispute as 'won' (releases creator reserve)
     * or 'lost' (reverses reserve + platform revenue against provider clearing and revokes entitlement).
     */
    public function resolveDispute(User $admin, Dispute $dispute, string $outcome, string $reason): Dispute
    {
        if (! $admin->hasStaffCapability('finance')) {
            throw new AuthorizationException('Staff finance capability is required to resolve disputes.');
        }

        if (! in_array($outcome, ['won', 'lost'], true)) {
            throw ValidationException::withMessages(['outcome' => ['Dispute outcome must be won or lost.']]);
        }

        return DB::transaction(function () use ($admin, $dispute, $outcome, $reason): Dispute {
            $lockedDispute = Dispute::query()->where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            if ($lockedDispute->status !== 'open') {
                return $lockedDispute;
            }

            $lockedOrder = Order::query()->where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();

            if ($outcome === 'won') {
                $destAccount = $lockedOrder->settled_at_utc === null
                    ? 'creator_pending_liability'
                    : 'creator_available_liability';

                if ($lockedOrder->creator_net_minor > 0) {
                    $this->ledger->postBalancedEntry(
                        currency: $lockedOrder->currency,
                        entryType: 'dispute_won_release',
                        referenceType: 'dispute',
                        referenceId: $lockedDispute->id,
                        description: "Released reserve after winning dispute {$lockedDispute->provider_dispute_id}",
                        lines: [
                            ['account_code' => 'creator_reserve_liability', 'owner_user_id' => $lockedOrder->creator_user_id, 'debit_minor' => $lockedOrder->creator_net_minor],
                            ['account_code' => $destAccount, 'owner_user_id' => $lockedOrder->creator_user_id, 'credit_minor' => $lockedOrder->creator_net_minor],
                        ],
                        actor: $admin,
                    );
                }

                $lockedOrder->update(['status' => 'paid']);
            } else {
                $creatorReversal = min($lockedDispute->amount_minor, $lockedOrder->creator_net_minor);
                $platformReversal = $lockedDispute->amount_minor - $creatorReversal;

                $this->ledger->postBalancedEntry(
                    currency: $lockedOrder->currency,
                    entryType: 'dispute_lost_reversal',
                    referenceType: 'dispute',
                    referenceId: $lockedDispute->id,
                    description: "Chargeback loss reversal for dispute {$lockedDispute->provider_dispute_id}",
                    lines: [
                        ['account_code' => 'creator_reserve_liability', 'owner_user_id' => $lockedOrder->creator_user_id, 'debit_minor' => $creatorReversal],
                        ['account_code' => 'platform_revenue', 'owner_user_id' => null, 'debit_minor' => $platformReversal],
                        ['account_code' => 'provider_clearing', 'owner_user_id' => null, 'credit_minor' => $lockedDispute->amount_minor],
                    ],
                    actor: $admin,
                );

                $lockedOrder->update([
                    'status' => 'refunded',
                    'refunded_amount_minor' => $lockedOrder->gross_amount_minor,
                ]);

                if ($lockedOrder->product_type === 'ppv_post') {
                    Entitlement::query()
                        ->where('user_id', $lockedOrder->buyer_user_id)
                        ->where('scope_type', 'post')
                        ->where('scope_id', $lockedOrder->product_ref_id)
                        ->update(['status' => 'revoked', 'revoked_at_utc' => now()->utc(), 'revoke_reason' => 'Dispute lost: '.$reason]);
                } elseif ($lockedOrder->product_type === 'subscription') {
                    Entitlement::query()
                        ->where('user_id', $lockedOrder->buyer_user_id)
                        ->where('creator_user_id', $lockedOrder->creator_user_id)
                        ->where('grant_type', 'subscription')
                        ->whereIn('status', ['active', 'grace'])
                        ->update(['status' => 'revoked', 'revoked_at_utc' => now()->utc(), 'revoke_reason' => 'Dispute lost: '.$reason]);

                    Subscription::query()
                        ->where('fan_user_id', $lockedOrder->buyer_user_id)
                        ->where('creator_user_id', $lockedOrder->creator_user_id)
                        ->whereIn('status', ['active', 'grace', 'canceled_at_period_end'])
                        ->update(['status' => 'revoked']);
                }
            }

            $lockedDispute->update([
                'status' => $outcome,
                'resolved_at_utc' => now()->utc(),
            ]);

            $this->auditLogger->record(
                actor: $admin,
                action: "finance.dispute_{$outcome}",
                targetType: 'dispute',
                targetPublicId: $lockedDispute->public_id,
                reason: $reason,
                afterState: ['order_public_id' => $lockedOrder->public_id, 'status' => $outcome],
            );

            return $lockedDispute->fresh() ?? $lockedDispute;
        });
    }

    /**
     * PRD Sections 12 & 13: Idempotent recurring subscription lifecycle handler for Stripe, Apple v2, and Google Play RTDN.
     */
    public function processSubscriptionLifecycleEvent(
        string $provider,
        string $eventId,
        string $eventKind,
        string $providerSubscriptionId,
        ?int $periodEndTimestamp = null,
    ): ?Subscription {
        return DB::transaction(function () use ($provider, $eventId, $eventKind, $providerSubscriptionId, $periodEndTimestamp): ?Subscription {
            $inserted = DB::table('provider_webhook_events')->insertOrIgnore([
                'provider' => $provider,
                'provider_event_id' => $eventId,
                'event_type' => $eventKind,
                'payload' => json_encode([
                    'provider_subscription_id' => $providerSubscriptionId,
                    'period_end_ts' => $periodEndTimestamp,
                ]),
                'processing_status' => 'received',
                'received_at_utc' => now()->utc(),
            ]);

            $sub = Subscription::query()
                ->where('provider_subscription_id', $providerSubscriptionId)
                ->lockForUpdate()
                ->first();

            if ($inserted === 0 || $sub === null) {
                return $sub;
            }

            $now = now()->utc();
            if ($eventKind === 'subscription_renewed') {
                $planVersion = SubscriptionPlanVersion::query()->find($sub->plan_version_id);
                $defaultEnd = $planVersion?->interval === 'weekly'
                    ? ($sub->current_period_end_utc ?? $now)->copy()->addWeek()
                    : ($sub->current_period_end_utc ?? $now)->copy()->addMonth();
                $newEnd = $periodEndTimestamp !== null && $periodEndTimestamp > $now->timestamp
                    ? \Carbon\Carbon::createFromTimestampUTC($periodEndTimestamp)
                    : $defaultEnd;

                $sub->update([
                    'status' => 'active',
                    'provider_native_status' => 'active',
                    'cancel_at_period_end' => false,
                    'current_period_end_utc' => $newEnd,
                    'paid_through_at_utc' => $newEnd,
                ]);

                Entitlement::query()
                    ->where('user_id', $sub->fan_user_id)
                    ->where('creator_user_id', $sub->creator_user_id)
                    ->where('grant_type', 'subscription')
                    ->update(['status' => 'active', 'expires_at_utc' => $newEnd]);
            } elseif ($eventKind === 'subscription_grace') {
                $sub->update([
                    'status' => 'grace',
                    'provider_native_status' => 'past_due',
                ]);

                Entitlement::query()
                    ->where('user_id', $sub->fan_user_id)
                    ->where('creator_user_id', $sub->creator_user_id)
                    ->where('grant_type', 'subscription')
                    ->where('status', 'active')
                    ->update(['status' => 'grace']);
            } elseif (in_array($eventKind, ['subscription_expired', 'subscription_revoked'], true)) {
                $nextStatus = $eventKind === 'subscription_revoked' ? 'revoked' : 'expired';
                $sub->update([
                    'status' => $nextStatus,
                    'provider_native_status' => $nextStatus,
                ]);

                Entitlement::query()
                    ->where('user_id', $sub->fan_user_id)
                    ->where('creator_user_id', $sub->creator_user_id)
                    ->where('grant_type', 'subscription')
                    ->whereIn('status', ['active', 'grace'])
                    ->update([
                        'status' => 'revoked',
                        'revoked_at_utc' => $now,
                        'revoke_reason' => "Provider lifecycle event: {$eventKind}",
                    ]);
            }

            DB::table('provider_webhook_events')
                ->where('provider', $provider)
                ->where('provider_event_id', $eventId)
                ->update(['processing_status' => 'processed', 'processed_at_utc' => $now]);

            return $sub->fresh() ?? $sub;
        });
    }

    /**
     * PRD Section 15: Automatically verifies creator Stripe Connect Express payout destination on `account.updated`.
     */
    public function handleConnectAccountUpdated(string $providerAccountRef, bool $payoutsEnabled): ?\App\Domains\Payout\Models\PayoutDestination
    {
        $dest = \App\Domains\Payout\Models\PayoutDestination::query()
            ->where('provider_account_ref', $providerAccountRef)
            ->first();

        if ($dest === null) {
            return null;
        }

        $dest->update([
            'verification_status' => $payoutsEnabled ? 'verified' : 'pending',
        ]);

        \App\Domains\Creator\Models\CreatorProfile::query()
            ->where('user_id', $dest->creator_user_id)
            ->update([
                'payout_onboarding_status' => $payoutsEnabled ? 'eligible' : 'in_progress',
            ]);

        return $dest->fresh() ?? $dest;
    }
}
