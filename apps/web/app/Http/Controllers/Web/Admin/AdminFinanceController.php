<?php

namespace App\Http\Controllers\Web\Admin;

use App\Domains\Commerce\Models\Order;
use App\Domains\Commerce\Models\PaymentGateway;
use App\Domains\Commerce\Models\ProviderProductMapping;
use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\Payout\Models\PayoutRequest;
use App\Domains\Payout\Services\CreatorEarningsAndPayoutService;
use App\Domains\Subscription\Models\Subscription;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminFinanceController extends Controller
{
    public function __construct(
        private readonly CommerceCheckoutAndBillingService $commerce,
        private readonly SubscriptionPlanAndCatalogService $planCatalog,
        private readonly CreatorEarningsAndPayoutService $payouts,
        private readonly LedgerService $ledger,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function commerce(): Response
    {
        $this->commerce->ensureDefaultGateways();

        $gateways = PaymentGateway::query()->orderBy('channel')->orderBy('code')->get();
        $orders = Order::query()
            ->with(['buyer', 'creator'])
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn (Order $o) => [
                'public_id' => $o->public_id,
                'buyer_username' => $o->buyer->username,
                'creator_username' => $o->creator->username,
                'product_type' => $o->product_type,
                'provider' => $o->provider,
                'status' => $o->status,
                'gross_minor' => $o->gross_amount_minor,
                'gross_formatted' => (new Money($o->gross_amount_minor, $o->currency))->formatted(),
                'refunded_minor' => $o->refunded_amount_minor,
                'paid_at_utc' => $o->paid_at_utc?->toIso8601String(),
            ]);

        $subscriptions = Subscription::query()
            ->with(['fan', 'creator', 'planVersion'])
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn (Subscription $s) => [
                'public_id' => $s->public_id,
                'fan_username' => $s->fan->username,
                'creator_username' => $s->creator->username,
                'interval' => $s->planVersion->interval,
                'status' => $s->status,
                'provider' => $s->provider,
                'paid_through_at_utc' => $s->paid_through_at_utc->toIso8601String(),
            ]);

        $catalogMappings = ProviderProductMapping::query()
            ->orderByDesc('id')
            ->limit(40)
            ->get();

        $disputes = \App\Domains\Ledger\Models\Dispute::query()
            ->with('order:id,public_id,product_type')
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn ($d): array => [
                'public_id' => $d->public_id,
                'order_public_id' => $d->order?->public_id ?? 'order',
                'provider' => $d->provider,
                'provider_dispute_id' => $d->provider_dispute_id,
                'amount_formatted' => (new Money($d->amount_minor, $d->currency))->formatted(),
                'status' => $d->status,
                'reason_code' => $d->reason_code,
            ]);

        return Inertia::render('Admin/Commerce', [
            'gateways' => $gateways,
            'orders' => $orders,
            'subscriptions' => $subscriptions,
            'catalogMappings' => $catalogMappings,
            'disputes' => $disputes,
            'trialBalance' => $this->ledger->trialBalance('USD'),
        ]);
    }

    public function openOrderDispute(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'reason_code' => ['required', 'string', 'min:3', 'max:80'],
        ]);

        $this->commerce->openDispute(
            order: $order,
            providerDisputeId: 'dp_'.strtolower(\Illuminate\Support\Str::random(14)),
            reasonCode: $validated['reason_code'],
        );

        return back()->with('success', "Dispute opened and creator earnings moved to reserve for order {$order->public_id}.");
    }

    public function resolveDispute(Request $request, \App\Domains\Ledger\Models\Dispute $dispute): RedirectResponse
    {
        $validated = $request->validate([
            'outcome' => ['required', 'string', 'in:won,lost'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->commerce->resolveDispute($admin, $dispute, $validated['outcome'], $validated['reason']);

        return back()->with('success', "Dispute {$dispute->public_id} resolved as [{$validated['outcome']}].");
    }

    public function toggleGateway(Request $request, PaymentGateway $gateway): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);

        /** @var User $admin */
        $admin = $request->user();
        $next = ! $gateway->enabled;
        $gateway->update(['enabled' => $next]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'finance.gateway_toggled',
            targetType: 'payment_gateway',
            targetPublicId: $gateway->public_id,
            reason: $validated['reason'],
            afterState: ['code' => $gateway->code, 'enabled' => $next],
        );

        return back()->with('success', "Gateway [{$gateway->display_name}] ".($next ? 'enabled' : 'safely disabled for new checkouts').'.');
    }

    public function syncCatalogMapping(Request $request, ProviderProductMapping $mapping): RedirectResponse
    {
        $validated = $request->validate([
            'readiness_state' => ['required', 'string', 'in:inactive,pending,ready,error'],
            'last_error' => ['nullable', 'string', 'max:300'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->planCatalog->syncNativeCatalogMapping(
            actor: $admin,
            mapping: $mapping,
            readinessState: $validated['readiness_state'],
            error: $validated['last_error'] ?? null,
        );

        return back()->with('success', "Native product [{$mapping->external_product_id}] synced as [{$validated['readiness_state']}].");
    }

    public function refundOrder(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:400'],
            'revoke_entitlement' => ['sometimes', 'boolean'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->commerce->processConfirmedRefund(
            admin: $admin,
            order: $order,
            refundAmountMinor: (int) $validated['amount_minor'],
            reason: $validated['reason'],
            revokeEntitlement: $request->boolean('revoke_entitlement', true),
        );

        return back()->with('success', "Refund confirmed and ledger adjusted for order {$order->public_id}.");
    }

    public function payouts(): Response
    {
        $requests = PayoutRequest::query()
            ->with(['creator', 'destination'])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (PayoutRequest $p) => [
                'public_id' => $p->public_id,
                'creator_username' => $p->creator->username,
                'masked_destination' => $p->destination?->masked_label,
                'amount_formatted' => (new Money($p->amount_minor, $p->currency))->formatted(),
                'status' => $p->status,
                'requested_at_utc' => $p->requested_at_utc->toIso8601String(),
                'paid_at_utc' => $p->paid_at_utc?->toIso8601String(),
                'review_reason' => $p->review_reason,
            ]);

        return Inertia::render('Admin/Payouts', [
            'payoutRequests' => $requests,
            'trialBalance' => $this->ledger->trialBalance('USD'),
        ]);
    }

    public function transitionPayout(Request $request, PayoutRequest $payout): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:approve,mark_paid,reject,fail'],
            'reason' => ['required', 'string', 'min:5', 'max:400'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $this->payouts->adminTransitionPayout($admin, $payout, $validated['action'], $validated['reason']);

        return back()->with('success', "Payout {$payout->public_id} updated ({$validated['action']}).");
    }

    public function retryPayout(Request $request, PayoutRequest $payout): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:400'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $retried = $this->payouts->retryFailedPayout($admin, $payout, $validated['reason']);

        return back()->with('success', "Created retry payout {$retried->public_id} from failed payout {$payout->public_id}.");
    }

    public function manualLedgerAdjustment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'creator_public_id' => ['required', 'string', 'size:26'],
            'direction' => ['required', 'string', 'in:credit_creator,debit_creator'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:10000000'],
            'currency' => ['nullable', 'string', 'size:3'],
            'reason' => ['required', 'string', 'min:5', 'max:400'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $creator = User::query()->where('public_id', $validated['creator_public_id'])->firstOrFail();

        $res = $this->payouts->recordManualLedgerAdjustment(
            admin: $admin,
            creator: $creator,
            amountMinor: (int) $validated['amount_minor'],
            direction: $validated['direction'],
            currency: $validated['currency'] ?? 'USD',
            reason: $validated['reason'],
        );

        return back()->with('success', "Manual ledger adjustment posted ({$res['journal_public_id']}).");
    }
}
