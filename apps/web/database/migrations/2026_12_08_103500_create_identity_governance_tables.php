<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PRD ROLE-03: deny-by-default staff capabilities
        Schema::create('staff_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('capability', 191);
            $table->foreignId('granted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->timestampTz('created_at');

            $table->unique(['user_id', 'capability']);
            $table->index('granted_by_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE staff_permissions ADD CONSTRAINT staff_permissions_capability_check CHECK (capability IN ('users', 'moderation', 'finance', 'settings', 'integrations', 'audit_read'))");
        }

        // PRD Section 02 & 22: scoped account restrictions with mandatory reason and optional expiry
        Schema::create('user_restrictions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('scope', 191);
            $table->text('reason');
            $table->foreignId('imposed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('revoke_reason')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'scope', 'revoked_at']);
            $table->index('imposed_by_user_id');
            $table->index('revoked_by_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE user_restrictions ADD CONSTRAINT user_restrictions_scope_check CHECK (scope IN ('publishing', 'messaging', 'live', 'purchases', 'withdrawals'))");
        }

        // PRD AUTH-02: versioned terms, privacy, age declaration, and marketing consents
        Schema::create('user_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('consent_type', 191);
            $table->text('policy_version');
            $table->boolean('accepted');
            $table->text('ip_hash')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestampTz('recorded_at');

            $table->index(['user_id', 'consent_type']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE user_consents ADD CONSTRAINT user_consents_type_check CHECK (consent_type IN ('terms', 'privacy', 'age_18_declaration', 'marketing', 'creator_terms', 'community_rules'))");
        }

        // PRD Section 06: connected devices & decoupled push tokens
        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('device_name');
            $table->text('platform');
            $table->unsignedBigInteger('personal_access_token_id')->nullable()->index();
            $table->string('web_session_id')->nullable()->index();
            $table->text('push_token')->nullable();
            $table->text('push_provider')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestampTz('last_active_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'revoked_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE user_devices ADD CONSTRAINT user_devices_platform_check CHECK (platform IN ('web', 'android', 'ios', 'other'))");
        }

        // PRD Section 06 & 08: user blocks & mutes
        Schema::create('user_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('blocked_user_id')->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestampTz('created_at');

            $table->unique(['blocker_user_id', 'blocked_user_id']);
            $table->index('blocked_user_id');
        });

        Schema::create('user_mutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('muter_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('muted_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['muter_user_id', 'muted_user_id']);
            $table->index('muted_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE user_blocks ADD CONSTRAINT user_blocks_no_self_check CHECK (blocker_user_id <> blocked_user_id)');
            DB::statement('ALTER TABLE user_mutes ADD CONSTRAINT user_mutes_no_self_check CHECK (muter_user_id <> muted_user_id)');
        }

        // PRD Section 06 & 29: account deletion requests preserving financial/audit obligations
        Schema::create('account_deletion_requests', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 191)->default('scheduled');
            $table->text('reason')->nullable();
            $table->json('obligations_snapshot')->nullable();
            $table->timestampTz('scheduled_purge_at');
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE account_deletion_requests ADD CONSTRAINT account_deletion_status_check CHECK (status IN ('pending', 'scheduled', 'completed', 'canceled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletion_requests');
        Schema::dropIfExists('user_mutes');
        Schema::dropIfExists('user_blocks');
        Schema::dropIfExists('user_devices');
        Schema::dropIfExists('user_consents');
        Schema::dropIfExists('user_restrictions');
        Schema::dropIfExists('staff_permissions');
    }
};
