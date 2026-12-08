<?php

namespace App\Domains\Subscription\Services;

use App\Domains\Commerce\Models\ProviderProductMapping;
use App\Domains\Configuration\Models\PlatformSetting;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Subscription\Models\SubscriptionPlan;
use App\Domains\Subscription\Models\SubscriptionPlanVersion;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PRD Section 12 (SUB-01..02) & Section 13 (Native Product-Catalog Design Gate):
 * Manages immutable weekly/monthly subscription plan versions and per-creator native StoreKit/Play Billing mappings.
 */
final readonly class SubscriptionPlanAndCatalogService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Creates or updates a creator's single-tier benefit plan with optional weekly and/or monthly prices.
     * Any price change appends a NEW immutable subscription_plan_versions row (never rewrites prior prices).
     *
     * @param  array<string, mixed>  $input
     * @return array{plan: SubscriptionPlan, active_versions: list<SubscriptionPlanVersion>}
     */
    public function upsertCreatorPlan(User $creator, array $input): array
    {
        if (! $creator->isApprovedCreator()) {
            throw new AuthorizationException('Approved creator status is required to configure subscription plans.');
        }

        $defaults = (array) (PlatformSetting::query()->where('setting_key', 'commerce.defaults')->value('setting_value') ?? []);
        $minMinor = (int) ($defaults['min_subscription_minor'] ?? 299);
        $maxMinor = (int) ($defaults['max_subscription_minor'] ?? 49999);
        $currency = strtoupper((string) ($input['currency'] ?? $defaults['currency'] ?? 'USD'));

        $weeklyPrice = isset($input['weekly_price_minor']) && $input['weekly_price_minor'] !== '' ? (int) $input['weekly_price_minor'] : null;
        $monthlyPrice = isset($input['monthly_price_minor']) && $input['monthly_price_minor'] !== '' ? (int) $input['monthly_price_minor'] : null;

        if ($weeklyPrice === null && $monthlyPrice === null) {
            throw ValidationException::withMessages([
                'monthly_price_minor' => ['Provide at least one weekly or monthly subscription price.'],
            ]);
        }

        foreach (['weekly_price_minor' => $weeklyPrice, 'monthly_price_minor' => $monthlyPrice] as $field => $val) {
            if ($val !== null && ($val < $minMinor || $val > $maxMinor)) {
                throw ValidationException::withMessages([
                    $field => ["Price must be between {$minMinor} and {$maxMinor} minor units ({$currency})."],
                ]);
            }
        }

        $benefitDescription = trim(strip_tags((string) ($input['benefit_description'] ?? 'Access all subscriber-only posts, 24-hour subscriber stories, and subscriber live streams.')));

        return DB::transaction(function () use ($creator, $benefitDescription, $weeklyPrice, $monthlyPrice, $currency): array {
            $plan = SubscriptionPlan::query()->updateOrCreate(
                ['creator_user_id' => $creator->id],
                [
                    'benefit_description' => $benefitDescription,
                    'is_active' => true,
                ]
            );

            CreatorProfile::query()
                ->where('user_id', $creator->id)
                ->update(['profile_mode' => 'subscription']);

            $activeVersions = [];
            foreach (['weekly' => $weeklyPrice, 'monthly' => $monthlyPrice] as $interval => $priceMinor) {
                $current = SubscriptionPlanVersion::query()
                    ->where('subscription_plan_id', $plan->id)
                    ->where('interval', $interval)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();

                if ($priceMinor === null) {
                    if ($current !== null) {
                        $current->update(['status' => 'archived']);
                    }
                    continue;
                }

                if ($current !== null && $current->price_minor === $priceMinor && $current->currency === $currency && $current->benefit_description === $benefitDescription) {
                    $activeVersions[] = $current;
                    continue;
                }

                if ($current !== null) {
                    $current->update(['status' => 'superseded']);
                }

                $nextVersion = ((int) SubscriptionPlanVersion::query()
                    ->where('subscription_plan_id', $plan->id)
                    ->where('interval', $interval)
                    ->max('version')) + 1;

                $newVersion = SubscriptionPlanVersion::query()->create([
                    'subscription_plan_id' => $plan->id,
                    'creator_user_id' => $creator->id,
                    'version' => $nextVersion,
                    'interval' => $interval,
                    'price_minor' => $priceMinor,
                    'currency' => $currency,
                    'benefit_description' => $benefitDescription,
                    'status' => 'active',
                    'effective_from_utc' => now()->utc(),
                ]);

                // Provision per-creator StoreKit & Google Play catalog entries in 'pending' state until store sync confirms 'ready'
                foreach (['apple_app_store', 'google_play'] as $store) {
                    $productType = $interval === 'weekly' ? 'subscription_weekly' : 'subscription_monthly';
                    ProviderProductMapping::query()->firstOrCreate(
                        [
                            'store' => $store,
                            'product_type' => $productType,
                            'product_ref_id' => $newVersion->id,
                        ],
                        [
                            'creator_user_id' => $creator->id,
                            'external_product_id' => "cp.creator.{$creator->public_id}.{$interval}.v{$nextVersion}",
                            'storefront_price_minor' => $priceMinor,
                            'storefront_currency' => $currency,
                            'readiness_state' => 'pending',
                        ]
                    );
                }

                $activeVersions[] = $newVersion;
            }

            return [
                'plan' => $plan->fresh() ?? $plan,
                'active_versions' => $activeVersions,
            ];
        });
    }

    /**
     * Admin or store-sync worker updates native catalog readiness (inactive | pending | ready | error).
     */
    public function syncNativeCatalogMapping(
        User $actor,
        ProviderProductMapping $mapping,
        string $readinessState,
        ?int $storefrontPriceMinor = null,
        ?string $error = null,
    ): ProviderProductMapping {
        if (! $actor->hasStaffCapability('finance') && ! $actor->hasStaffCapability('integrations')) {
            throw new AuthorizationException('Finance or integrations capability required to sync native product catalog.');
        }

        $mapping->update([
            'readiness_state' => $readinessState,
            'storefront_price_minor' => $storefrontPriceMinor ?? $mapping->storefront_price_minor,
            'last_error' => $error,
            'synced_at_utc' => now()->utc(),
        ]);

        $this->auditLogger->record(
            actor: $actor,
            action: 'commerce.native_catalog_synced',
            targetType: 'provider_product_mapping',
            targetPublicId: $mapping->public_id,
            reason: "Readiness state updated to {$readinessState}",
        );

        return $mapping->fresh() ?? $mapping;
    }

    /**
     * Returns active weekly/monthly options for a creator along with store-specific native readiness flags (INT-14).
     *
     * @return list<array<string, mixed>>
     */
    public function activePlansForCreator(User $creator, ?string $store = null): array
    {
        $versions = SubscriptionPlanVersion::query()
            ->where('creator_user_id', $creator->id)
            ->where('status', 'active')
            ->orderBy('interval')
            ->get();

        return $versions->map(function (SubscriptionPlanVersion $v) use ($store) {
            $money = new Money($v->price_minor, $v->currency);
            $native = null;
            if ($store !== null && in_array($store, ['apple_app_store', 'google_play'], true)) {
                $productType = $v->interval === 'weekly' ? 'subscription_weekly' : 'subscription_monthly';
                $mapping = ProviderProductMapping::query()
                    ->where('store', $store)
                    ->where('product_type', $productType)
                    ->where('product_ref_id', $v->id)
                    ->first();

                $native = [
                    'store' => $store,
                    'external_product_id' => $mapping?->external_product_id,
                    'readiness_state' => $mapping?->readiness_state ?? 'inactive',
                    'purchasable' => $mapping !== null && $mapping->readiness_state === 'ready',
                    'storefront_price' => $mapping !== null
                        ? (new Money($mapping->storefront_price_minor, $mapping->storefront_currency))->toArray()
                        : null,
                ];
            }

            return [
                'plan_version_public_id' => $v->public_id,
                'version' => $v->version,
                'interval' => $v->interval,
                'price' => $money->toArray(),
                'benefit_description' => $v->benefit_description,
                'native_catalog' => $native,
            ];
        })->values()->all();
    }
}
