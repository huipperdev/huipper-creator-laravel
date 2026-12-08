<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PRD BRAND-01..04: versioned dynamic brand configurations with draft, atomic publish, and rollback
        Schema::create('brand_configurations', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->unsignedInteger('version')->unique();
            $table->text('status')->index();
            $table->text('app_name');
            $table->text('default_page_title');
            $table->text('meta_description');
            $table->char('primary_hex', 7);
            $table->text('logo_light_path')->nullable();
            $table->text('logo_dark_path')->nullable();
            $table->text('square_mark_path')->nullable();
            $table->text('favicon_path')->nullable();
            $table->text('social_share_image_path')->nullable();
            $table->text('support_email');
            $table->text('support_url');
            $table->text('footer_text');
            $table->jsonb('light_tokens');
            $table->jsonb('dark_tokens');
            $table->jsonb('contrast_report');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->unsignedInteger('rollback_from_version')->nullable();
            $table->text('change_note')->nullable();
            $table->timestampsTz();

            $table->index('created_by_user_id');
            $table->index('published_by_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE brand_configurations ADD CONSTRAINT brand_configurations_status_check CHECK (status IN ('draft', 'published', 'archived'))");
        }

        // PRD ADM-01..04: schema-validated runtime settings & version history
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->text('setting_key')->unique();
            $table->text('group_name')->index();
            $table->jsonb('setting_value');
            $table->unsignedInteger('revision')->default(1);
            $table->boolean('is_public_safe')->default(false);
            $table->text('apply_timing')->default('immediate');
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index('updated_by_user_id');
        });

        Schema::create('platform_setting_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_setting_id')->constrained('platform_settings')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->jsonb('previous_value')->nullable();
            $table->jsonb('new_value');
            $table->text('reason')->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['platform_setting_id', 'revision']);
            $table->index('changed_by_user_id');
        });

        // PRD Section 24 APP-01..02: Dedicated Mobile App connection profiles & runtime controls
        Schema::create('mobile_clients', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->text('name');
            $table->text('environment')->index();
            $table->text('client_key')->unique();
            $table->text('previous_client_key')->nullable()->index();
            $table->timestampTz('previous_key_grace_until')->nullable();
            $table->text('website_origin');
            $table->text('api_base_url');
            $table->text('websocket_origin');
            $table->boolean('domain_verified')->default(false);
            $table->timestampTz('domain_verified_at')->nullable();
            $table->timestampTz('last_health_check_at')->nullable();
            $table->text('last_health_status')->nullable();
            $table->unsignedInteger('min_android_build')->default(1);
            $table->unsignedInteger('recommended_android_build')->default(1);
            $table->unsignedInteger('min_ios_build')->default(1);
            $table->unsignedInteger('recommended_ios_build')->default(1);
            $table->text('android_package_id')->default('com.huipper.creator_platform');
            $table->text('ios_bundle_id')->default('com.huipper.creatorPlatform');
            $table->text('android_store_url')->nullable();
            $table->text('ios_store_url')->nullable();
            $table->jsonb('feature_flags');
            $table->text('status')->default('active')->index();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index('created_by_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE mobile_clients ADD CONSTRAINT mobile_clients_environment_check CHECK (environment IN ('local', 'staging', 'production'))");
            DB::statement("ALTER TABLE mobile_clients ADD CONSTRAINT mobile_clients_status_check CHECK (status IN ('active', 'revoked'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_clients');
        Schema::dropIfExists('platform_setting_revisions');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('brand_configurations');
    }
};
