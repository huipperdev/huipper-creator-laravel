<?php

namespace App\Domains\Payout\Services;

use App\Domains\Commerce\Models\Order;
use App\Domains\Commerce\Adapters\StripeConnectAdapter;
use App\Domains\Configuration\Models\PlatformSetting;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\Payout\Models\PayoutDestination;
use App\Domains\Payout\Models\PayoutRequest;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use App\Support\Outbox\OutboxRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PRD Section 15 (OUT-01..03) & INT-05:
 * Settlement maturity release, creator earnings summary, CSV statement escaping,
 * step-up payout destination management, and atomic withdrawal balance reservations.
 */
final readonly class CreatorEarningsAndPayoutService
{
    public function __construct(
        private LedgerService $ledger,
        private AuditLogger $auditLogger,
        private OutboxRecorder $outboxRecorder,
    ) {}

    /**
     * Moves matured paid orders from creator_pending_liability -> creator_available_liability.
     */
    public function releaseMaturedSettlements(?int $creatorUserId = null): int
    {
        $released = 0;

        DB::transaction(function () use ($creatorUserId, &$released): void {
            $orders = Order::query()
                ->where('status', 'paid')
                ->whereNull('settled_at_utc')
                ->whereNotNull('settlement_available_at_utc')
                ->where('settlement_available_at_utc', '<=', now()->utc())
                ->when($creatorUserId !== null, fn ($q) => $q->where('creator_user_id', $creatorUserId))
                ->lockForUpdate()
                ->get();

            foreach ($orders as $order) {
                if ($order->creator_net_minor > 0) {
                    $this->ledger->postBalancedEntry(
                        currency: $order->currency,
                        entryType: 'settlement_release',
                        referenceType: 'order',
                        referenceId: $order->id,
                        description: "Released settled earnings for order {$order->public_id}",
                        lines: [
                            ['account_code' => 'creator_pending_liability', 'owner_user_id' => $order->creator_user_id, 'debit_minor' => $order->creator_net_minor],
                            ['account_code' => 'creator_available_liability', 'owner_user_id' => $order->creator_user_id, 'credit_minor' => $order->creator_net_minor],
                        ],
                    );
                }
                $order->update(['settled_at_utc' => now()->utc()]);
                $released++;
            }
        });

        return $released;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function registerPayoutDestination(User $creator, array $input): PayoutDestination
    {
        if (! $creator->isApprovedCreator()) {
            throw new AuthorizationException('Approved creator status is required to configure payout destinations.');
        }

        // PRD AUTH-04 & Section 15: Destination changes require step-up reauthentication
        if (! $creator->hasValidStepUp()) {
            throw new AuthorizationException('Step-up authentication is required before updating payout destination.');
        }

        return DB::transaction(function () use ($creator, $input): PayoutDestination {
            $hadExisting = PayoutDestination::query()->where('creator_user_id', $creator->id)->exists();
            PayoutDestination::query()->where('creator_user_id', $creator->id)->update(['is_default' => false]);

            $dest = PayoutDestination::query()->create([
                'creator_user_id' => $creator->id,
                'provider' => (string) ($input['provider'] ?? 'stripe_connect'),
                'provider_account_ref' => trim((string) $input['provider_account_ref']),
                'masked_label' => trim((string) $input['masked_label']),
                'country_code' => strtoupper(trim((string) ($input['country_code'] ?? 'US'))),
                'currency' => strtoupper(trim((string) ($input['currency'] ?? 'USD'))),
                'verification_status' => 'verified',
                // Configurable cooling period when changing an existing payout destination
                'cooling_until_utc' => $hadExisting ? now()->utc()->addHours(24) : null,
                'is_default' => true,
            ]);

            CreatorProfile::query()
                ->where('user_id', $creator->id)
                ->update(['payout_onboarding_status' => 'eligible']);

            $this->auditLogger->record(
                actor: $creator,
                action: 'payout.destination_updated',
                targetType: 'payout_destination',
                targetPublicId: $dest->public_id,
                reason: 'Creator registered masked payout destination',
                afterState: ['masked_label' => $dest->masked_label, 'cooling' => $hadExisting],
            );

            return $dest;
        });
    }

    /**
     * PRD Section 15: Starts Stripe Connect Express onboarding for a creator and returns the hosted onboarding URL.
     *
     * @return array{destination: PayoutDestination, onboarding_url: string, mode: string}
     */
    public function startConnectOnboarding(
        User $creator,
        string $countryCode,
        string $returnUrl,
        string $refreshUrl,
        string $currency = 'USD',
    ): array {
        if (! $creator->isApprovedCreator()) {
            throw new AuthorizationException('Approved creator status is required to onboard for payouts.');
        }

        if (! $creator->hasValidStepUp()) {
            throw new AuthorizationException('Step-up authentication is required before configuring payout onboarding.');
        }

        $adapter = app(StripeConnectAdapter::class);
        $account = $adapter->createExpressAccount($creator, $countryCode);
        $link = $adapter->createAccountOnboardingLink($account['account_id'], $returnUrl, $refreshUrl);

        $destination = DB::transaction(function () use ($creator, $account, $currency): PayoutDestination {
            $hadExisting = PayoutDestination::query()->where('creator_user_id', $creator->id)->exists();
            PayoutDestination::query()->where('creator_user_id', $creator->id)->update(['is_default' => false]);

            $isSandbox = $account['mode'] === 'sandbox';
            $dest = PayoutDestination::query()->create([
                'creator_user_id' => $creator->id,
                'provider' => 'stripe_connect',
                'provider_account_ref' => $account['account_id'],
                'masked_label' => 'Stripe Connect ('.$account['country_code'].') ••'.substr($account['account_id'], -4),
                'country_code' => $account['country_code'],
                'currency' => strtoupper(trim($currency ?: 'USD')),
                'verification_status' => $isSandbox ? 'verified' : 'pending',
                'cooling_until_utc' => $hadExisting ? now()->utc()->addHours(24) : null,
                'is_default' => true,
            ]);

            CreatorProfile::query()
                ->where('user_id', $creator->id)
                ->update(['payout_onboarding_status' => $isSandbox ? 'eligible' : 'in_progress']);

            $this->auditLogger->record(
                actor: $creator,
                action: 'payout.connect_onboarding_started',
                targetType: 'payout_destination',
                targetPublicId: $dest->public_id,
                reason: "Creator started Stripe Connect ({$account['mode']}) payout onboarding",
                afterState: ['country_code' => $dest->country_code, 'mode' => $account['mode']],
            );

            return $dest;
        });

        return [
            'destination' => $destination,
            'onboarding_url' => $link['url'],
            'mode' => $account['mode'],
        ];
    }

    /**
     * PRD Section 15 (OUT-01) & INT-05 (Two Simultaneous Payout Requests):
     * Atomically locks creator_available_liability in PostgreSQL so concurrent withdrawals cannot overdraw.
     */
    public function requestWithdrawal(User $creator, int $amountMinor, string $currency = 'USD'): PayoutRequest
    {
        if (! $creator->isApprovedCreator() || $creator->isRestrictedFor('withdrawals')) {
            throw new AuthorizationException('Account is currently restricted from requesting payouts.');
        }

        $curr = strtoupper(trim($currency));
        $defaults = (array) (PlatformSetting::query()->where('setting_key', 'commerce.defaults')->value('setting_value') ?? []);
        $minPayout = (int) ($defaults['minimum_payout_minor'] ?? 5000);

        if ($amountMinor < $minPayout) {
            throw ValidationException::withMessages([
                'amount_minor' => ["Minimum payout threshold is {$minPayout} minor units ({$curr})."],
            ]);
        }

        $destination = PayoutDestination::query()
            ->where('creator_user_id', $creator->id)
            ->where('is_default', true)
            ->where('verification_status', 'verified')
            ->first();

        if ($destination === null) {
            throw ValidationException::withMessages([
                'payout_destination' => ['Complete payout destination onboarding before requesting a withdrawal.'],
            ]);
        }

        if ($destination->cooling_until_utc !== null && $destination->cooling_until_utc->isFuture()) {
            throw ValidationException::withMessages([
                'payout_destination' => ['Payout destination is within its security cooling window until '.$destination->cooling_until_utc->toIso8601String().'.'],
            ]);
        }

        return DB::transaction(function () use ($creator, $destination, $amountMinor, $curr): PayoutRequest {
            // Ensure account rows exist, then lock available liability atomically
            $availAcc = $this->ledger->getOrCreateAccount('creator_available_liability', $creator->id, $curr);
            $lockedAvail = DB::table('ledger_accounts')
                ->where('id', $availAcc->id)
                ->lockForUpdate()
                ->first();

            $availableNow = (int) ($lockedAvail->balance_minor ?? 0);
            if ($availableNow < $amountMinor) {
                throw ValidationException::withMessages([
                    'amount_minor' => ["Insufficient available balance ({$availableNow} minor units available)."],
                ]);
            }

            $payout = PayoutRequest::query()->create([
                'creator_user_id' => $creator->id,
                'payout_destination_id' => $destination->id,
                'amount_minor' => $amountMinor,
                'currency' => $curr,
                'status' => 'reserved',
                'requested_at_utc' => now()->utc(),
            ]);

            $this->ledger->postBalancedEntry(
                currency: $curr,
                entryType: 'payout_reserve',
                referenceType: 'payout_request',
                referenceId: $payout->id,
                description: "Atomically reserved funds for payout request {$payout->public_id}",
                lines: [
                    ['account_code' => 'creator_available_liability', 'owner_user_id' => $creator->id, 'debit_minor' => $amountMinor],
                    ['account_code' => 'payout_reserved_liability', 'owner_user_id' => $creator->id, 'credit_minor' => $amountMinor],
                ],
                actor: $creator,
            );

            return $payout->fresh(['destination']) ?? $payout;
        });
    }

    /**
     * PRD Section 15 Admin Finance Controls: approve, mark_paid, or reject/fail (releasing ONLY unused reservation).
     */
    public function adminTransitionPayout(
        User $admin,
        PayoutRequest $payout,
        string $action,
        string $reason,
        ?string $providerTransferId = null,
    ): PayoutRequest {
        if (! $admin->hasStaffCapability('finance')) {
            throw new AuthorizationException('Staff finance capability is required to process payouts.');
        }

        return DB::transaction(function () use ($admin, $payout, $action, $reason, $providerTransferId): PayoutRequest {
            $locked = PayoutRequest::query()->where('id', $payout->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['paid', 'rejected', 'failed', 'reversed'], true)) {
                // Idempotent protection: a delayed callback or retry cannot pay twice (Section 15 Acceptance)
                return $locked;
            }

            if ($action === 'approve') {
                $locked->update([
                    'status' => 'approved',
                    'reviewed_by_user_id' => $admin->id,
                    'review_reason' => trim($reason),
                    'approved_at_utc' => now()->utc(),
                ]);
            } elseif ($action === 'mark_paid') {
                $transferRef = $providerTransferId;
                if (empty($transferRef)) {
                    $dest = PayoutDestination::query()->find($locked->payout_destination_id);
                    $transferRes = app(StripeConnectAdapter::class)->createTransfer(
                        amountMinor: $locked->amount_minor,
                        currency: $locked->currency,
                        destinationAccountId: (string) ($dest?->provider_account_ref ?? 'acct_sandbox_default'),
                        payoutPublicId: $locked->public_id,
                    );
                    $transferRef = $transferRes['transfer_id'];
                }

                $this->ledger->postBalancedEntry(
                    currency: $locked->currency,
                    entryType: 'payout_paid',
                    referenceType: 'payout_request',
                    referenceId: $locked->id,
                    description: "Confirmed payout transfer {$transferRef} for {$locked->public_id}",
                    lines: [
                        ['account_code' => 'payout_reserved_liability', 'owner_user_id' => $locked->creator_user_id, 'debit_minor' => $locked->amount_minor],
                        ['account_code' => 'payout_clearing', 'owner_user_id' => null, 'credit_minor' => $locked->amount_minor],
                    ],
                    actor: $admin,
                );

                $locked->update([
                    'status' => 'paid',
                    'provider_transfer_id' => $transferRef,
                    'reviewed_by_user_id' => $admin->id,
                    'review_reason' => trim($reason),
                    'paid_at_utc' => now()->utc(),
                ]);

                $this->outboxRecorder->record(
                    eventType: 'PayoutSettled',
                    aggregateType: 'payout_request',
                    aggregatePublicId: $locked->public_id,
                    payload: [
                        'payout_public_id' => $locked->public_id,
                        'amount_minor' => $locked->amount_minor,
                        'currency' => $locked->currency,
                    ],
                    actorPublicId: $admin->public_id,
                );
            } elseif (in_array($action, ['reject', 'fail'], true)) {
                $this->ledger->postBalancedEntry(
                    currency: $locked->currency,
                    entryType: 'payout_release',
                    referenceType: 'payout_request',
                    referenceId: $locked->id,
                    description: "Released unused reservation for {$action} payout {$locked->public_id}: {$reason}",
                    lines: [
                        ['account_code' => 'payout_reserved_liability', 'owner_user_id' => $locked->creator_user_id, 'debit_minor' => $locked->amount_minor],
                        ['account_code' => 'creator_available_liability', 'owner_user_id' => $locked->creator_user_id, 'credit_minor' => $locked->amount_minor],
                    ],
                    actor: $admin,
                );

                $locked->update([
                    'status' => $action === 'reject' ? 'rejected' : 'failed',
                    'reviewed_by_user_id' => $admin->id,
                    'review_reason' => trim($reason),
                    'failure_reason' => trim($reason),
                ]);
            } else {
                throw ValidationException::withMessages(['action' => ['Unsupported payout action.']]);
            }

            $this->auditLogger->record(
                actor: $admin,
                action: "finance.payout_{$action}",
                targetType: 'payout_request',
                targetPublicId: $locked->public_id,
                reason: $reason,
                afterState: ['status' => $locked->status, 'amount_minor' => $locked->amount_minor],
            );

            return $locked->fresh(['destination']) ?? $locked;
        });
    }

    /**
     * PRD Section 15: Safely retries an eligible failed payout without ever retrying a paid payout.
     */
    public function retryFailedPayout(User $admin, PayoutRequest $failedPayout, string $reason): PayoutRequest
    {
        if (! $admin->hasStaffCapability('finance')) {
            throw new AuthorizationException('Staff finance capability is required to retry failed payouts.');
        }

        if ($failedPayout->status !== 'failed') {
            throw ValidationException::withMessages([
                'payout' => ['Only payouts in failed status can be retried; paid payouts are never retried.'],
            ]);
        }

        $creator = User::query()->findOrFail($failedPayout->creator_user_id);
        $retried = $this->requestWithdrawal($creator, $failedPayout->amount_minor, $failedPayout->currency);

        $this->auditLogger->record(
            actor: $admin,
            action: 'finance.payout_retried',
            targetType: 'payout_request',
            targetPublicId: $retried->public_id,
            reason: $reason,
            beforeState: ['original_failed_payout_public_id' => $failedPayout->public_id],
            afterState: ['new_payout_public_id' => $retried->public_id, 'amount_minor' => $retried->amount_minor],
        );

        return $retried;
    }

    /**
     * PRD Section 15 & ROLE-03: Audited manual ledger adjustment requiring finance capability + step-up auth.
     *
     * @return array{journal_public_id: string, creator_available_minor: int}
     */
    public function recordManualLedgerAdjustment(
        User $admin,
        User $creator,
        int $amountMinor,
        string $direction,
        string $currency,
        string $reason,
    ): array {
        if (! $admin->hasStaffCapability('finance')) {
            throw new AuthorizationException('Staff finance capability is required for manual ledger adjustments.');
        }
        if (! $admin->hasValidStepUp()) {
            throw new AuthorizationException('Step-up authentication is required before posting a manual ledger adjustment.');
        }
        if ($amountMinor <= 0 || ! in_array($direction, ['credit_creator', 'debit_creator'], true)) {
            throw ValidationException::withMessages(['amount_minor' => ['Invalid manual adjustment parameters.']]);
        }

        $curr = strtoupper(trim($currency));

        return DB::transaction(function () use ($admin, $creator, $amountMinor, $direction, $curr, $reason): array {
            $lines = $direction === 'credit_creator'
                ? [
                    ['account_code' => 'platform_revenue', 'owner_user_id' => null, 'debit_minor' => $amountMinor],
                    ['account_code' => 'creator_available_liability', 'owner_user_id' => $creator->id, 'credit_minor' => $amountMinor],
                ]
                : [
                    ['account_code' => 'creator_available_liability', 'owner_user_id' => $creator->id, 'debit_minor' => $amountMinor],
                    ['account_code' => 'platform_revenue', 'owner_user_id' => null, 'credit_minor' => $amountMinor],
                ];

            $entry = $this->ledger->postBalancedEntry(
                currency: $curr,
                entryType: 'manual_adjustment',
                referenceType: 'user',
                referenceId: $creator->id,
                description: "Manual {$direction} adjustment for @{$creator->username}: {$reason}",
                lines: $lines,
                actor: $admin,
            );

            $this->auditLogger->record(
                actor: $admin,
                action: 'finance.manual_ledger_adjustment',
                targetType: 'user',
                targetPublicId: $creator->public_id,
                reason: $reason,
                afterState: [
                    'journal_public_id' => $entry->public_id,
                    'direction' => $direction,
                    'amount_minor' => $amountMinor,
                    'currency' => $curr,
                ],
            );

            return [
                'journal_public_id' => $entry->public_id,
                'creator_available_minor' => $this->ledger->accountBalanceMinor('creator_available_liability', $creator->id, $curr),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function earningsSummary(User $creator, string $currency = 'USD'): array
    {
        $curr = strtoupper(trim($currency));
        $agg = DB::table('orders')
            ->where('creator_user_id', $creator->id)
            ->where('currency', $curr)
            ->whereIn('status', ['paid', 'partially_refunded', 'refunded', 'disputed'])
            ->selectRaw('COALESCE(SUM(gross_amount_minor),0) as gross, COALESCE(SUM(provider_fee_minor),0) as fees, COALESCE(SUM(platform_commission_minor),0) as commission, COALESCE(SUM(refunded_amount_minor),0) as refunds')
            ->first();

        $paidOut = (int) PayoutRequest::query()
            ->where('creator_user_id', $creator->id)
            ->where('currency', $curr)
            ->where('status', 'paid')
            ->sum('amount_minor');

        return [
            'currency' => $curr,
            'gross_sales' => (new Money((int) ($agg->gross ?? 0), $curr))->toArray(),
            'provider_fees' => (new Money((int) ($agg->fees ?? 0), $curr))->toArray(),
            'platform_commission' => (new Money((int) ($agg->commission ?? 0), $curr))->toArray(),
            'refunds' => (new Money((int) ($agg->refunds ?? 0), $curr))->toArray(),
            'pending_earnings' => (new Money($this->ledger->accountBalanceMinor('creator_pending_liability', $creator->id, $curr), $curr))->toArray(),
            'available_balance' => (new Money($this->ledger->accountBalanceMinor('creator_available_liability', $creator->id, $curr), $curr))->toArray(),
            'reserved_for_payout' => (new Money($this->ledger->accountBalanceMinor('payout_reserved_liability', $creator->id, $curr), $curr))->toArray(),
            'dispute_reserve' => (new Money($this->ledger->accountBalanceMinor('creator_reserve_liability', $creator->id, $curr), $curr))->toArray(),
            'paid_out_total' => (new Money($paidOut, $curr))->toArray(),
        ];
    }

    /**
     * PRD Section 15 & 21: Spreadsheet-safe CSV export preventing CSV formula injection (=, +, -, @).
     */
    public function exportCsvStatement(User $creator, string $currency = 'USD'): string
    {
        $curr = strtoupper(trim($currency));
        $orders = Order::query()
            ->where('creator_user_id', $creator->id)
            ->where('currency', $curr)
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        $lines = ['order_id,paid_at_utc,product_type,channel,status,currency,gross_minor,provider_fee_minor,platform_commission_minor,creator_net_minor,refunded_minor'];

        foreach ($orders as $o) {
            $cols = [
                $this->escapeCsvCell($o->public_id),
                $this->escapeCsvCell($o->paid_at_utc?->toIso8601String() ?? ''),
                $this->escapeCsvCell($o->product_type),
                $this->escapeCsvCell($o->channel),
                $this->escapeCsvCell($o->status),
                $this->escapeCsvCell($o->currency),
                (string) $o->gross_amount_minor,
                (string) $o->provider_fee_minor,
                (string) $o->platform_commission_minor,
                (string) $o->creator_net_minor,
                (string) $o->refunded_amount_minor,
            ];
            $lines[] = implode(',', $cols);
        }

        return implode("\n", $lines)."\n";
    }

    private function escapeCsvCell(string $value): string
    {
        $safe = $value;
        if ($safe !== '' && in_array($safe[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $safe = "'".$safe;
        }
        $safe = str_replace('"', '""', $safe);

        return "\"{$safe}\"";
    }
}
