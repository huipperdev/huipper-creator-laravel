<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PRD Section 14 & DATA-04: Append-Only Balanced Double-Entry Financial Ledger
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('account_code', 191); // provider_clearing | provider_fee_expense | tax_payable | platform_revenue | creator_pending_liability | creator_available_liability | creator_reserve_liability | payout_reserved_liability | payout_clearing | refund_contra_revenue
            $table->text('account_type'); // asset | liability | revenue | expense
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->char('currency', 3)->default('USD');
            $table->bigInteger('balance_minor')->default(0);
            $table->timestampsTz();

            $table->index(['account_code', 'owner_user_id', 'currency'], 'ledger_acc_lookup_idx');
            $table->index('owner_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ledger_accounts ADD CONSTRAINT ledger_accounts_type_check CHECK (account_type IN ('asset', 'liability', 'revenue', 'expense'))");
            DB::statement("CREATE UNIQUE INDEX ledger_accounts_unique_owner_currency_uidx ON ledger_accounts (account_code, COALESCE(owner_user_id, 0), currency)");
        }

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->char('currency', 3)->default('USD');
            $table->text('entry_type'); // payment_capture | settlement_release | refund | dispute_hold | dispute_won | dispute_lost | payout_reserve | payout_paid | payout_release | manual_adjustment
            $table->string('reference_type', 191);
            $table->unsignedBigInteger('reference_id');
            $table->string('correlation_id', 191)->index();
            $table->text('description');
            $table->foreignId('reverses_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('posted_at_utc')->index();

            $table->index(['reference_type', 'reference_id']);
            $table->index('reverses_entry_id');
            $table->index('actor_user_id');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('debit_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->timestampTz('created_at');

            $table->index('journal_entry_id');
            $table->index('ledger_account_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_single_side_check CHECK ((debit_minor > 0 AND credit_minor = 0) OR (credit_minor > 0 AND debit_minor = 0))');
        }

        // PRD Section 14: Refunds & Disputes
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('provider', 191);
            $table->text('provider_refund_id')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('USD');
            $table->string('status', 191)->default('pending')->index(); // pending | confirmed | failed
            $table->text('reason');
            $table->boolean('revokes_entitlement')->default(true);
            $table->foreignId('initiated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('confirmed_at_utc')->nullable();
            $table->timestampsTz();

            $table->index('order_id');
            $table->index('initiated_by_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_status_check CHECK (status IN ('pending', 'confirmed', 'failed'))");
            DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_amount_check CHECK (amount_minor > 0)');
        }

        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('provider', 191);
            $table->string('provider_dispute_id', 191);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('USD');
            $table->string('status', 191)->default('open')->index(); // open | won | lost
            $table->text('reason_code');
            $table->timestampTz('evidence_due_at_utc')->nullable();
            $table->timestampTz('resolved_at_utc')->nullable();
            $table->timestampsTz();

            $table->unique(['provider', 'provider_dispute_id']);
            $table->index('order_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE disputes ADD CONSTRAINT disputes_status_check CHECK (status IN ('open', 'won', 'lost'))");
        }

        // PRD Section 15 (OUT-01..03): Creator Payout Destinations & Atomic Withdrawals
        Schema::create('payout_destinations', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->string('provider', 191); // stripe_connect | bank_transfer
            $table->text('provider_account_ref');
            $table->text('masked_label'); // e.g. "Bank Ã¢â‚¬Â¢Ã¢â‚¬Â¢Ã¢â‚¬Â¢Ã¢â‚¬Â¢ 4242"
            $table->char('country_code', 2)->default('US');
            $table->char('currency', 3)->default('USD');
            $table->string('verification_status', 191)->default('verified'); // pending | verified | restricted
            $table->timestampTz('cooling_until_utc')->nullable();
            $table->boolean('is_default')->default(true);
            $table->timestampsTz();

            $table->index(['creator_user_id', 'is_default']);
        });

        Schema::create('payout_requests', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('payout_destination_id')->constrained('payout_destinations')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('USD');
            $table->string('status', 191)->default('reserved')->index(); // reserved | approved | processing | paid | failed | rejected | reversed
            $table->string('provider_transfer_id', 191)->nullable()->unique();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_reason')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestampTz('requested_at_utc');
            $table->timestampTz('approved_at_utc')->nullable();
            $table->timestampTz('paid_at_utc')->nullable();
            $table->timestampsTz();

            $table->index(['creator_user_id', 'status']);
            $table->index('payout_destination_id');
            $table->index('reviewed_by_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payout_requests ADD CONSTRAINT payout_requests_status_check CHECK (status IN ('reserved', 'approved', 'processing', 'paid', 'failed', 'rejected', 'reversed'))");
            DB::statement('ALTER TABLE payout_requests ADD CONSTRAINT payout_requests_amount_check CHECK (amount_minor > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_requests');
        Schema::dropIfExists('payout_destinations');
        Schema::dropIfExists('disputes');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('ledger_accounts');
    }
};
