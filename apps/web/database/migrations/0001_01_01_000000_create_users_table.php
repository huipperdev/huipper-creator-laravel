<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->text('display_name');
            $table->text('username');
            $table->string('username_normalized', 191)->unique();
            $table->text('email');
            $table->string('email_normalized', 191)->unique();
            $table->timestampTz('email_verified_at')->nullable();
            $table->text('pending_email')->nullable();
            $table->text('pending_email_token_hash')->nullable();
            $table->timestampTz('pending_email_expires_at')->nullable();
            $table->text('password');

            // PRD Section 02: primary product role is fan or creator; admin is separately provisioned
            $table->string('primary_role', 191)->default('fan');
            $table->boolean('is_staff_admin')->default(false)->index();
            $table->boolean('is_owner_admin')->default(false);

            // PRD Section 02: state model
            $table->string('account_state', 191)->default('unverified')->index();
            $table->string('creator_review_state', 191)->default('not_applied')->index();

            // Preferences & privacy
            $table->string('theme_preference', 191)->default('system');
            $table->string('locale', 191)->default('en');
            $table->boolean('presence_visible')->default(true);
            $table->json('notification_preferences')->nullable();

            // PRD AUTH-04: MFA & step-up authentication
            $table->boolean('mfa_enabled')->default(false);
            $table->text('mfa_secret_encrypted')->nullable();
            $table->text('mfa_recovery_codes_encrypted')->nullable();
            $table->timestampTz('mfa_confirmed_at')->nullable();
            $table->timestampTz('step_up_verified_until')->nullable();

            // Lifecycle & moderation metadata (non-destructive)
            $table->timestampTz('suspended_at')->nullable();
            $table->text('suspension_reason')->nullable();
            $table->text('support_notes')->nullable();
            $table->timestampTz('deletion_requested_at')->nullable();
            $table->timestampTz('deleted_at')->nullable();

            $table->rememberToken();
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_primary_role_check CHECK (primary_role IN ('fan', 'creator'))");
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_account_state_check CHECK (account_state IN ('unverified', 'active', 'restricted', 'suspended', 'deletion_requested', 'deleted'))");
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_creator_review_state_check CHECK (creator_review_state IN ('not_applied', 'draft', 'submitted', 'changes_requested', 'approved', 'rejected'))");
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_theme_preference_check CHECK (theme_preference IN ('system', 'light', 'dark'))");
        }

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
