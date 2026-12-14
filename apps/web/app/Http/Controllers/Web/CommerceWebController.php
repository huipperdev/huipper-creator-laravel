<?php

namespace App\Http\Controllers\Web;

use App\Domains\Commerce\Models\Order;
use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Payout\Models\PayoutDestination;
use App\Domains\Payout\Models\PayoutRequest;
use App\Domains\Payout\Services\CreatorEarningsAndPayoutService;
use App\Domains\Subscription\Models\Subscription;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CommerceWebController extends Controller
{
    public function __construct(
        private readonly SubscriptionPlanAndCatalogService $planCatalog,
        private readonly CommerceCheckoutAndBillingService $commerce,
        private readonly CreatorEarningsAndPayoutService $payouts,
    ) {}

    public function subscriptions(Request $request): Response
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
                'price_formatted' => (new Money($s->planVersion->price_minor, $s->planVersion->currency))->formatted(),
                'status' => $s->status,
                'cancel_at_period_end' => $s->cancel_at_period_end,
                'paid_through_at_utc' => $s->paid_through_at_utc->toIso8601String(),
                'provider' => $s->provider,
            ]);

        $orders = Order::query()
            ->with('creator')
            ->where('buyer_user_id', $fan->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (Order $o) => [
                'public_id' => $o->public_id,
                'creator_username' => $o->creator->username,
                'product_type' => $o->product_type,
                'status' => $o->status,
                'gross_formatted' => (new Money($o->gross_amount_minor, $o->currency))->formatted(),
                'paid_at_utc' => $o->paid_at_utc?->toIso8601String(),
            ]);

        return Inertia::render('Workspace/Subscriptions', [
            'subscriptions' => $subs,
            'orders' => $orders,
        ]);
    }

    public function purchases(Request $request): Response
    {
        /** @var User $fan */
        $fan = $request->user();

        $orders = Order::query()
            ->with('creator:id,public_id,username,display_name')
            ->where('buyer_user_id', $fan->id)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Order $o): array => [
                'public_id' => $o->public_id,
                'creator_username' => $o->creator?->username ?? 'creator',
                'creator_display_name' => $o->creator?->display_name ?? 'Creator',
                'product_type' => $o->product_type,
                'channel' => $o->channel,
                'provider' => $o->provider,
                'status' => $o->status,
                'currency' => $o->currency,
                'gross_formatted' => (new Money($o->gross_amount_minor, $o->currency))->formatted(),
                'tax_formatted' => (new Money($o->tax_minor, $o->currency))->formatted(),
                'refunded_formatted' => $o->refunded_amount_minor > 0
                    ? (new Money($o->refunded_amount_minor, $o->currency))->formatted()
                    : null,
                'paid_at_utc' => $o->paid_at_utc?->utc()->toIso8601String(),
                'created_at_utc' => $o->created_at?->utc()->toIso8601String(),
            ]);

        return Inertia::render('Workspace/Purchases', [
            'orders' => $orders,
        ]);
    }

    public function cancelSubscription(Request $request, string $subscriptionPublicId): RedirectResponse
    {
        /** @var User $fan */
        $fan = $request->user();
        $sub = Subscription::query()->where('public_id', $subscriptionPublicId)->firstOrFail();
        $this->commerce->cancelSubscriptionAtPeriodEnd($fan, $sub);

        return back()->with('success', 'Subscription renewal canceled. Your paid access remains active through the end of the current period.');
    }

    public function sandboxWebCheckout(Request $request): RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        $validated = $request->validate([
            'product_type' => ['required', 'string', 'in:subscription,ppv_post'],
            'plan_version_public_id' => ['nullable', 'string'],
            'post_public_id' => ['nullable', 'string'],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();
        $stripeAdapter = app(\App\Domains\Commerce\Adapters\StripeConnectAdapter::class);
        $stripeCreds = $stripeAdapter->resolveCredentials();
        $useLiveStripe = $stripeCreds['mode'] === 'production' && ! empty($stripeCreds['secret_key']);

        if ($useLiveStripe) {
            $quote = $this->commerce->createQuote($buyer, array_merge($validated, ['provider' => 'stripe_connect']));
            $order = $this->commerce->createOrderFromQuote($buyer, $quote->public_id, 'web');
            $returnUrl = route('app.checkout.return', ['orderPublicId' => $order->public_id]);
            $session = $stripeAdapter->createCheckoutSession($order, $returnUrl.'?state=success', $returnUrl.'?state=canceled');

            return Inertia::location($session['checkout_url']);
        }

        $quote = $this->commerce->createQuote($buyer, array_merge($validated, ['provider' => 'sandbox_web']));
        $order = $this->commerce->createOrderFromQuote($buyer, $quote->public_id, 'web');

        $this->commerce->recordVerifiedPayment(
            order: $order,
            providerEventId: 'evt_web_'.Str::ulid(),
            providerTransactionId: 'tx_web_'.Str::ulid(),
        );

        return back()->with('success', 'Payment verified and access unlocked.');
    }

    public function checkoutReturn(Request $request, string $orderPublicId): Response
    {
        /** @var User $buyer */
        $buyer = $request->user();
        $order = Order::query()
            ->with('creator:id,public_id,username,display_name')
            ->where('public_id', $orderPublicId)
            ->firstOrFail();

        abort_unless($order->buyer_user_id === $buyer->id, 403, 'You do not own this checkout order.');

        return Inertia::render('Workspace/CheckoutReturn', [
            'order' => [
                'public_id' => $order->public_id,
                'product_type' => $order->product_type,
                'provider' => $order->provider,
                'status' => $order->status,
                'gross_formatted' => (new Money($order->gross_amount_minor, $order->currency))->formatted(),
                'creator_username' => $order->creator?->username ?? 'creator',
                'creator_display_name' => $order->creator?->display_name ?? 'Creator',
                'paid_at_utc' => $order->paid_at_utc?->utc()->toIso8601String(),
            ],
            'canceled' => $request->query('state') === 'canceled',
        ]);
    }

    public function creatorEarnings(Request $request): Response
    {
        /** @var User $creator */
        $creator = $request->user();
        abort_unless($creator->isApprovedCreator(), 403);

        $currency = strtoupper((string) $request->query('currency', 'USD'));
        $summary = $this->payouts->earningsSummary($creator, $currency);
        $plans = $this->planCatalog->activePlansForCreator($creator);

        $destinations = PayoutDestination::query()
            ->where('creator_user_id', $creator->id)
            ->orderByDesc('is_default')
            ->get()
            ->map(fn (PayoutDestination $d) => [
                'public_id' => $d->public_id,
                'provider' => $d->provider,
                'masked_label' => $d->masked_label,
                'currency' => $d->currency,
                'verification_status' => $d->verification_status,
                'cooling_until_utc' => $d->cooling_until_utc?->toIso8601String(),
                'is_default' => $d->is_default,
            ]);

        $payoutHistory = PayoutRequest::query()
            ->with('destination')
            ->where('creator_user_id', $creator->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (PayoutRequest $p) => [
                'public_id' => $p->public_id,
                'amount_formatted' => (new Money($p->amount_minor, $p->currency))->formatted(),
                'status' => $p->status,
                'masked_destination' => $p->destination?->masked_label,
                'requested_at_utc' => $p->requested_at_utc->toIso8601String(),
                'paid_at_utc' => $p->paid_at_utc?->toIso8601String(),
                'review_reason' => $p->review_reason,
            ]);

        return Inertia::render('Workspace/Earnings', [
            'summary' => $summary,
            'plans' => $plans,
            'destinations' => $destinations,
            'payoutHistory' => $payoutHistory,
        ]);
    }

    public function upsertPlans(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'weekly_price_minor' => ['nullable', 'integer'],
            'monthly_price_minor' => ['nullable', 'integer'],
            'benefit_description' => ['required', 'string', 'min:10', 'max:600'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $this->planCatalog->upsertCreatorPlan($creator, $validated);

        return back()->with('success', 'Subscription plan version published.');
    }

    public function registerPayoutDestination(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'string', 'in:stripe_connect,bank_transfer'],
            'provider_account_ref' => ['required', 'string', 'min:4', 'max:120'],
            'masked_label' => ['required', 'string', 'min:4', 'max:80'],
            'country_code' => ['required', 'string', 'size:2'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $this->payouts->registerPayoutDestination($creator, $validated);

        return back()->with('success', 'Masked payout destination saved.');
    }

    public function startConnectOnboarding(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $validated = $request->validate([
            'country_code' => ['required', 'string', 'size:2'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $returnUrl = route('creator.earnings');
        $res = $this->payouts->startConnectOnboarding(
            creator: $creator,
            countryCode: $validated['country_code'],
            returnUrl: $returnUrl,
            refreshUrl: $returnUrl,
            currency: $validated['currency'] ?? 'USD',
        );

        if ($res['mode'] === 'production') {
            return Inertia::location($res['onboarding_url']);
        }

        return redirect()->route('creator.earnings')
            ->with('success', "Stripe Connect Express onboarding verified (sandbox: {$res['destination']->masked_label}).");
    }

    public function requestPayout(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:100'],
        ]);

        /** @var User $creator */
        $creator = $request->user();
        $this->payouts->requestWithdrawal($creator, (int) $validated['amount_minor']);

        return back()->with('success', 'Withdrawal requested and balance reserved atomically.');
    }

    public function downloadStatementCsv(Request $request): HttpResponse
    {
        /** @var User $creator */
        $creator = $request->user();
        abort_unless($creator->isApprovedCreator(), 403);

        $csv = $this->payouts->exportCsvStatement($creator, 'USD');

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="earnings-statement-USD.csv"',
        ]);
    }
}
