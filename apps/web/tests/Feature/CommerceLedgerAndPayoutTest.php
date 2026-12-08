<?php

namespace Tests\Feature;

use App\Domains\Commerce\Models\Order;
use App\Domains\Commerce\Models\PaymentGateway;
use App\Domains\Commerce\Models\ProviderProductMapping;
use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Content\Models\Post;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Identity\Models\UserConsent;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\Payout\Models\PayoutRequest;
use App\Domains\Payout\Services\CreatorEarningsAndPayoutService;
use App\Domains\Subscription\Models\Subscription;
use App\Domains\Subscription\Models\SubscriptionPlanVersion;
use App\Domains\Subscription\Services\ContentEntitlementService;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommerceLedgerAndPayoutTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_HEADERS = [
        'X-Mobile-Client-Key' => 'cp_pub_local_default_client',
    ];

    public function test_immutable_plan_versions_and_native_store_catalog_readiness_gate(): void
    {
        $creator = $this->makeApprovedCreator('plan_creator');
        $fan = User::factory()->create();
        $financeAdmin = User::factory()->ownerAdmin()->create();

        $creatorHeaders = array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$creator->createToken('Web')->plainTextToken,
        ]);
        $fanHeaders = array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$fan->createToken('iOS')->plainTextToken,
        ]);

        // Creator creates v1 weekly ($4.99) + monthly ($14.99)
        $res1 = $this->withHeaders($creatorHeaders)->postJson('/api/v1/creator/plans', [
            'weekly_price_minor' => 499,
            'monthly_price_minor' => 1499,
            'benefit_description' => 'Subscriber posts, 24h subscriber stories, and live sessions.',
        ])->assertCreated();

        // Updating monthly price creates immutable v2 without mutating v1
        $this->withHeaders($creatorHeaders)->postJson('/api/v1/creator/plans', [
            'weekly_price_minor' => 499,
            'monthly_price_minor' => 1999,
            'benefit_description' => 'Subscriber posts, 24h subscriber stories, and live sessions.',
        ])->assertCreated();

        $v1Monthly = SubscriptionPlanVersion::query()
            ->where('creator_user_id', $creator->id)
            ->where('interval', 'monthly')
            ->where('version', 1)
            ->firstOrFail();
        $v2Monthly = SubscriptionPlanVersion::query()
            ->where('creator_user_id', $creator->id)
            ->where('interval', 'monthly')
            ->where('version', 2)
            ->firstOrFail();

        $this->assertSame(1499, $v1Monthly->price_minor);
        $this->assertSame('superseded', $v1Monthly->status);
        $this->assertSame(1999, $v2Monthly->price_minor);
        $this->assertSame('active', $v2Monthly->status);

        // Native iOS quote blocked until catalog mapping reaches 'ready' (INT-14)
        $this->app['auth']->forgetGuards();
        $this->withHeaders($fanHeaders)->postJson('/api/v1/quotes', [
            'product_type' => 'subscription',
            'plan_version_public_id' => $v2Monthly->public_id,
            'provider' => 'apple_app_store',
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'NATIVE_CATALOG_NOT_READY');

        // Admin syncs native Apple catalog mapping to 'ready' -> quote now succeeds
        $mapping = ProviderProductMapping::query()
            ->where('store', 'apple_app_store')
            ->where('product_ref_id', $v2Monthly->id)
            ->firstOrFail();

        /** @var SubscriptionPlanAndCatalogService $catalogService */
        $catalogService = app(SubscriptionPlanAndCatalogService::class);
        $catalogService->syncNativeCatalogMapping($financeAdmin, $mapping, 'ready');

        $this->withHeaders($fanHeaders)->postJson('/api/v1/quotes', [
            'product_type' => 'subscription',
            'plan_version_public_id' => $v2Monthly->public_id,
            'provider' => 'apple_app_store',
        ])->assertCreated()
            ->assertJsonPath('data.gross_amount.amount_minor', 1999);
    }

    public function test_webhook_replay_deduplication_single_active_sub_safe_gateway_disable_and_ledger_balance(): void
    {
        $creator = $this->makeApprovedCreator('commerce_creator');
        $fan = User::factory()->create();

        /** @var SubscriptionPlanAndCatalogService $planService */
        $planService = app(SubscriptionPlanAndCatalogService::class);
        $planResult = $planService->upsertCreatorPlan($creator, [
            'monthly_price_minor' => 1000,
            'benefit_description' => 'Full subscriber access to posts and stories.',
        ]);
        $monthlyVersion = $planResult['active_versions'][0];

        $fanHeaders = array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$fan->createToken('Web')->plainTextToken,
        ]);

        // 1. Server quote + idempotent order
        $quoteId = (string) $this->withHeaders($fanHeaders)->postJson('/api/v1/quotes', [
            'product_type' => 'subscription',
            'plan_version_public_id' => $monthlyVersion->public_id,
            'provider' => 'stripe_connect',
        ])->assertCreated()->json('data.quote_public_id');

        $orderId = (string) $this->withHeaders(array_merge($fanHeaders, [
            'Idempotency-Key' => 'idem-order-sub-00001',
        ]))->postJson('/api/v1/orders', [
            'quote_public_id' => $quoteId,
            'channel' => 'web',
        ])->assertCreated()->json('data.order_public_id');

        // 2. Safe-disable stripe_connect -> blocks NEW checkouts (503) while existing signed webhook STILL processes (INT-11)!
        PaymentGateway::query()->where('code', 'stripe_connect')->update(['enabled' => false]);

        $this->withHeaders($fanHeaders)->postJson('/api/v1/quotes', [
            'product_type' => 'subscription',
            'plan_version_public_id' => $monthlyVersion->public_id,
            'provider' => 'stripe_connect',
        ])->assertStatus(503)
            ->assertJsonPath('error.code', 'PROVIDER_UNAVAILABLE');

        $webhookPayload = json_encode([
            'event_id' => 'evt_stripe_replay_001',
            'order_public_id' => $orderId,
            'provider_transaction_id' => 'pi_stripe_001',
            'actual_provider_fee_minor' => 60,
            'provider_subscription_id' => 'sub_stripe_001',
        ]);
        $sig = hash_hmac('sha256', (string) $webhookPayload, (string) config('app.key'));

        // First webhook delivery captures payment & posts balanced ledger
        $this->call('POST', '/api/v1/webhooks/stripe_connect', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
        ], (string) $webhookPayload)->assertOk();

        // Replayed webhook delivery (INT-01) is idempotent: no duplicate journal entry or double creator credit
        $this->call('POST', '/api/v1/webhooks/stripe_connect', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
        ], (string) $webhookPayload)->assertOk();

        /** @var LedgerService $ledger */
        $ledger = app(LedgerService::class);
        // PRD Section 14 exact math: $10.00 gross - $0.60 fee = $9.40; 20% = $1.88 platform, $7.52 creator
        $this->assertSame(752, $ledger->accountBalanceMinor('creator_pending_liability', $creator->id, 'USD'));
        $this->assertSame(188, $ledger->accountBalanceMinor('platform_revenue', null, 'USD'));
        $this->assertTrue($ledger->trialBalance('USD')['balanced']);

        // Re-enable gateway -> duplicate subscription for same fan-creator pair is rejected (SUB-03)
        PaymentGateway::query()->where('code', 'stripe_connect')->update(['enabled' => true]);
        $this->withHeaders($fanHeaders)->postJson('/api/v1/quotes', [
            'product_type' => 'subscription',
            'plan_version_public_id' => $monthlyVersion->public_id,
            'provider' => 'stripe_connect',
        ])->assertStatus(422);
    }

    public function test_refund_revokes_sub_preserving_ppv_and_atomic_payout_prevents_overdraw(): void
    {
        $creator = $this->makeApprovedCreator('payout_creator');
        $fan = User::factory()->create();
        $otherFan = User::factory()->create();
        $financeAdmin = User::factory()->ownerAdmin()->create();
        $nonFinanceStaff = User::factory()->staffAdmin()->create();

        // Non-finance staff denied on admin finance routes (ROLE-03)
        $this->actingAs($nonFinanceStaff)->get('/admin/commerce')->assertForbidden();
        $this->actingAs($nonFinanceStaff)->get('/admin/payouts')->assertForbidden();

        /** @var SubscriptionPlanAndCatalogService $planService */
        $planService = app(SubscriptionPlanAndCatalogService::class);
        /** @var CommerceCheckoutAndBillingService $commerce */
        $commerce = app(CommerceCheckoutAndBillingService::class);
        /** @var CreatorEarningsAndPayoutService $payouts */
        $payouts = app(CreatorEarningsAndPayoutService::class);
        /** @var ContentEntitlementService $entitlements */
        $entitlements = app(ContentEntitlementService::class);
        /** @var LedgerService $ledger */
        $ledger = app(LedgerService::class);

        $planVer = $planService->upsertCreatorPlan($creator, [
            'monthly_price_minor' => 2000,
            'benefit_description' => 'Monthly membership benefits.',
        ])['active_versions'][0];

        // Fan buys subscription ($20) and an independent PPV post ($80)
        $subQuote = $commerce->createQuote($fan, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $planVer->public_id,
            'provider' => 'sandbox_web',
        ]);
        $subOrder = $commerce->createOrderFromQuote($fan, $subQuote->public_id, 'web');
        $commerce->recordVerifiedPayment($subOrder, 'evt_sub_100', 'tx_sub_100', 100, 'sub_100');

        $ppvPost = Post::query()->create([
            'creator_user_id' => $creator->id,
            'caption' => 'Exclusive workshop recording',
            'access_mode' => 'ppv',
            'ppv_price_minor' => 8000,
            'ppv_currency' => 'USD',
            'state' => 'published',
            'published_at_utc' => now()->utc(),
        ]);
        $ppvQuote = $commerce->createQuote($fan, [
            'product_type' => 'ppv_post',
            'post_public_id' => $ppvPost->public_id,
            'provider' => 'sandbox_web',
        ]);
        $ppvOrder = $commerce->createOrderFromQuote($fan, $ppvQuote->public_id, 'web');
        $commerce->recordVerifiedPayment($ppvOrder, 'evt_ppv_100', 'tx_ppv_100', 200);

        // Refund subscription -> revokes subscription entitlement, PRESERVES independent PPV post entitlement (UAT-09)
        $commerce->processConfirmedRefund($financeAdmin, $subOrder, 2000, 'Customer requested cancellation refund');
        $this->assertFalse($entitlements->hasActiveSubscription($fan, $creator->id));
        $this->assertTrue($entitlements->hasPpvPostGrant($fan, $ppvPost));

        // Mature PPV order settlement -> moves creator_pending_liability -> creator_available_liability
        Order::query()->where('id', $ppvOrder->id)->update(['settlement_available_at_utc' => now()->utc()->subMinute()]);
        $released = $payouts->releaseMaturedSettlements($creator->id);
        $this->assertSame(1, $released);

        $availableMinor = $ledger->accountBalanceMinor('creator_available_liability', $creator->id, 'USD');
        $this->assertGreaterThanOrEqual(6000, $availableMinor);

        // Creator sets step-up verified, registers payout destination, and requests full available balance
        $creator->update(['step_up_verified_until' => now()->utc()->addMinutes(15)]);
        $payouts->registerPayoutDestination($creator, [
            'provider' => 'stripe_connect',
            'provider_account_ref' => 'acct_123456',
            'masked_label' => 'Bank •••• 9876',
            'country_code' => 'US',
        ]);

        $req1 = $payouts->requestWithdrawal($creator, $availableMinor, 'USD');
        $this->assertSame('reserved', $req1->status);
        $this->assertSame(0, $ledger->accountBalanceMinor('creator_available_liability', $creator->id, 'USD'));

        // Simultaneous second withdrawal attempt MUST fail cleanly without overdrawing (INT-05)
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            $payouts->requestWithdrawal($creator, 5000, 'USD');
        } finally {
            // Confirm payout settlement & idempotent duplicate mark_paid callback + global trial balance
            $payouts->adminTransitionPayout($financeAdmin, $req1, 'approve', 'Verified payout batch');
            $payouts->adminTransitionPayout($financeAdmin, $req1, 'mark_paid', 'Bank transfer confirmed', 'tr_bank_001');
            $payouts->adminTransitionPayout($financeAdmin, $req1, 'mark_paid', 'Duplicate callback retry', 'tr_bank_001');

            $this->assertSame('paid', PayoutRequest::query()->findOrFail($req1->id)->status);
            $this->assertTrue($ledger->trialBalance('USD')['balanced']);

            // Cross-account native store transaction restore conflict check (Section 12)
            Order::query()->where('id', $ppvOrder->id)->update(['provider' => 'apple_app_store', 'provider_transaction_id' => 'apple_orig_tx_999']);
            $otherHeaders = array_merge(self::CLIENT_HEADERS, [
                'Authorization' => 'Bearer '.$otherFan->createToken('iOS')->plainTextToken,
            ]);
            $this->app['auth']->forgetGuards();
            $this->withHeaders($otherHeaders)->postJson('/api/v1/billing/restore', [
                'store' => 'apple_app_store',
                'transactions' => [
                    ['external_product_id' => 'cp.ppv.1', 'store_transaction_id' => 'apple_orig_tx_999'],
                ],
            ])->assertStatus(409)
                ->assertJsonPath('error.code', 'ACCOUNT_CONFLICT');
        }
    }

    private function makeApprovedCreator(string $username): User
    {
        $creator = User::factory()->approvedCreator()->create(['username' => $username]);
        CreatorProfile::query()->create(['user_id' => $creator->id, 'profile_mode' => 'subscription']);
        UserConsent::query()->create([
            'user_id' => $creator->id,
            'consent_type' => 'community_rules',
            'policy_version' => '2026.12.1',
            'accepted' => true,
            'recorded_at' => now()->utc(),
        ]);

        return $creator;
    }
}
