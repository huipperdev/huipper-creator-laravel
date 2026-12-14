<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('referral_rewards', function (Blueprint $table): void {
            if (! Schema::hasColumn('referral_rewards', 'redeemed_at_utc')) {
                $table->timestampTz('redeemed_at_utc')->nullable()->after('granted_at_utc');
            }
            if (! Schema::hasColumn('referral_rewards', 'redeemed_subscription_id')) {
                $table->unsignedBigInteger('redeemed_subscription_id')->nullable()->after('redeemed_at_utc');
            }
        });

        try {
            DB::statement('ALTER TABLE referral_rewards DROP CHECK referral_rewards_status_chk');
        } catch (\Throwable) {
            // Constraint may already be updated or non-MySQL driver
        }

        try {
            DB::statement("ALTER TABLE referral_rewards ADD CONSTRAINT referral_rewards_status_chk CHECK (status IN ('granted', 'redeemed', 'revoked'))");
        } catch (\Throwable) {
        }
    }

    public function down(): void
    {
        try {
            DB::statement('ALTER TABLE referral_rewards DROP CHECK referral_rewards_status_chk');
            DB::statement("ALTER TABLE referral_rewards ADD CONSTRAINT referral_rewards_status_chk CHECK (status IN ('granted', 'revoked'))");
        } catch (\Throwable) {
        }

        Schema::table('referral_rewards', function (Blueprint $table): void {
            if (Schema::hasColumn('referral_rewards', 'redeemed_subscription_id')) {
                $table->dropColumn('redeemed_subscription_id');
            }
            if (Schema::hasColumn('referral_rewards', 'redeemed_at_utc')) {
                $table->dropColumn('redeemed_at_utc');
            }
        });
    }
};
