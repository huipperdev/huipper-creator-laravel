<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PRD Section 13 & 23: Installed Payment Gateways & Safe Disable
        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('code', 191)->unique(); // stripe_connect | apple_app_store | google_play | sandbox_web
            $table->text('display_name');
            $table->text('channel'); // web | ios | android
            $table->string('mode', 191)->default('sandbox'); // sandbox | live
            $table->boolean('enabled')->default(true)->index();
            $table->boolean('webhook_ready')->default(true);
            $table->json('supported_currencies');
            $table->text('credentials_encrypted')->nullable();
            $table->timestampTz('last_tested_at_utc')->nullable();
            $table->text('last_test_status')->nullable();
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payment_gateways ADD CONSTRAINT payment_gateways_mode_check CHECK (mode IN ('sandbox', 'live'))");
            DB::statement("ALTER TABLE payment_gateways ADD CONSTRAINT payment_gateways_channel_check CHECK (channel IN ('web', 'ios', 'android'))");
        }

        // PRD Section 12 (SUB-01..02): Immutable Subscription Plan Versions (weekly/monthly same creator benefit)
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('creator_user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->text('benefit_description');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('subscription_plan_versions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('interval', 191); // weekly | monthly
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3)->default('USD');
            $table->text('benefit_description');
            $table->string('status', 191)->default('active')->index(); // active | superseded | archived
            $table->timestampTz('effective_from_utc');
            $table->timestampsTz();

            $table->unique(['subscription_plan_id', 'interval', 'version'], 'sub_plan_interval_ver_unique');
            $table->index(['creator_user_id', 'interval', 'status'], 'sub_plan_creator_active_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE subscription_plan_versions ADD CONSTRAINT sub_plan_ver_interval_check CHECK (interval IN ('weekly', 'monthly'))");
            DB::statement("ALTER TABLE subscription_plan_versions ADD CONSTRAINT sub_plan_ver_status_check CHECK (status IN ('active', 'superseded', 'archived'))");
            DB::statement('ALTER TABLE subscription_plan_versions ADD CONSTRAINT sub_plan_ver_price_check CHECK (price_minor >= 100)');
        }

        // PRD Section 13 & INT-14: Per-Creator Native Store Product Catalog Readiness Gate
        Schema::create('provider_product_mappings', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->string('store', 191); // apple_app_store | google_play
            $table->string('product_type', 191); // subscription_weekly | subscription_monthly | ppv_post | locked_message | paid_send
            $table->unsignedBigInteger('product_ref_id'); // subscription_plan_version_id or post_id
            $table->string('external_product_id', 191);
            $table->unsignedBigInteger('storefront_price_minor');
            $table->char('storefront_currency', 3)->default('USD');
            $table->string('readiness_state', 191)->default('pending')->index(); // inactive | pending | ready | error
            $table->text('last_error')->nullable();
            $table->timestampTz('synced_at_utc')->nullable();
            $table->timestampsTz();

            $table->unique(['store', 'product_type', 'product_ref_id'], 'ppm_store_product_unique');
            $table->unique(['store', 'external_product_id'], 'ppm_store_external_unique');
            $table->index(['creator_user_id', 'store', 'readiness_state'], 'ppm_creator_store_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE provider_product_mappings ADD CONSTRAINT ppm_store_check CHECK (store IN ('apple_app_store', 'google_play'))");
            DB::statement("ALTER TABLE provider_product_mappings ADD CONSTRAINT ppm_readiness_check CHECK (readiness_state IN ('inactive', 'pending', 'ready', 'error'))");
        }

        // PRD Section 14 (PAY-01..03): Server-Side Quotes, Orders & Payment Attempts
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('buyer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->string('product_type', 191); // subscription | ppv_post | locked_message | paid_send
            $table->unsignedBigInteger('product_ref_id');
            $table->foreignId('plan_version_id')->nullable()->constrained('subscription_plan_versions')->nullOnDelete();
            $table->string('provider', 191); // stripe_connect | apple_app_store | google_play | sandbox_web
            $table->char('currency', 3)->default('USD');
            $table->unsignedBigInteger('gross_amount_minor');
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('estimated_provider_fee_minor')->default(0);
            $table->unsignedInteger('commission_bps')->default(2000);
            $table->text('disclosure_summary');
            $table->timestampTz('expires_at_utc')->index();
            $table->timestampTz('consumed_at_utc')->nullable();
            $table->timestampsTz();

            $table->index(['buyer_user_id', 'creator_user_id']);
            $table->index('plan_version_id');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('quote_id')->nullable()->constrained('quotes')->nullOnDelete();
            $table->foreignId('buyer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->string('product_type', 191); // subscription | ppv_post | locked_message | paid_send
            $table->unsignedBigInteger('product_ref_id');
            $table->text('channel'); // web | ios | android
            $table->string('provider', 191);
            $table->string('environment', 191)->default('sandbox');
            $table->string('provider_transaction_id', 191)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->unsignedBigInteger('gross_amount_minor');
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('provider_fee_minor')->default(0);
            $table->unsignedBigInteger('platform_commission_minor')->default(0);
            $table->unsignedBigInteger('creator_net_minor')->default(0);
            $table->unsignedInteger('commission_bps_snapshot')->default(2000);
            $table->unsignedBigInteger('refunded_amount_minor')->default(0);
            $table->string('status', 191)->default('created')->index();
            $table->timestampTz('paid_at_utc')->nullable();
            $table->timestampTz('settled_at_utc')->nullable()->index();
            $table->timestampTz('settlement_available_at_utc')->nullable()->index();
            $table->timestampsTz();

            $table->unique(['provider', 'environment', 'provider_transaction_id'], 'orders_provider_tx_unique');
            $table->index(['buyer_user_id', 'status', 'created_at'], 'orders_buyer_status_idx');
            $table->index(['creator_user_id', 'status', 'created_at'], 'orders_creator_status_idx');
            $table->index('quote_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN ('created', 'payment_pending', 'paid', 'failed', 'canceled', 'partially_refunded', 'refunded', 'disputed'))");
            DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_no_self_purchase_check CHECK (buyer_user_id <> creator_user_id)');
        }

        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('provider', 191);
            $table->text('provider_reference')->nullable();
            $table->string('status', 191)->default('initiated');
            $table->text('failure_code')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestampsTz();

            $table->index('order_id');
        });

        // PRD Section 12 & DATA-02: At most ONE effective subscription per fan-creator pair
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('fan_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('plan_version_id')->constrained('subscription_plan_versions')->restrictOnDelete();
            $table->text('channel'); // web | ios | android
            $table->string('provider', 191);
            $table->string('environment', 191)->default('sandbox');
            $table->string('provider_subscription_id', 191);
            $table->text('provider_native_status')->nullable();
            $table->string('status', 191)->default('pending')->index();
            $table->timestampTz('current_period_start_utc');
            $table->timestampTz('current_period_end_utc');
            $table->timestampTz('paid_through_at_utc')->index();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestampTz('canceled_at_utc')->nullable();
            $table->timestampsTz();

            $table->unique(['provider', 'environment', 'provider_subscription_id'], 'subs_provider_sub_unique');
            $table->index(['creator_user_id', 'fan_user_id', 'paid_through_at_utc'], 'subs_creator_fan_expiry_idx');
            $table->index('plan_version_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check CHECK (status IN ('pending', 'active', 'grace', 'past_due', 'canceled_at_period_end', 'expired', 'revoked'))");
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_no_self_check CHECK (fan_user_id <> creator_user_id)');
            DB::statement("CREATE UNIQUE INDEX subscriptions_one_effective_per_pair_uidx ON subscriptions (fan_user_id, creator_user_id) WHERE status IN ('pending', 'active', 'grace', 'past_due', 'canceled_at_period_end')");
        }

        // PRD Section 13 & 28: Deduplicated Provider Webhook Events
        Schema::create('provider_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 191);
            $table->string('environment', 191)->default('sandbox');
            $table->string('provider_event_id', 191);
            $table->text('event_type');
            $table->json('payload');
            $table->string('processing_status', 191)->default('received'); // received | processed | failed
            $table->timestampTz('received_at_utc');
            $table->timestampTz('processed_at_utc')->nullable();

            $table->unique(['provider', 'environment', 'provider_event_id'], 'pwe_provider_env_event_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_webhook_events');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('payment_attempts');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('provider_product_mappings');
        Schema::dropIfExists('subscription_plan_versions');
        Schema::dropIfExists('subscription_plans');
        Schema::dropIfExists('payment_gateways');
    }
};
