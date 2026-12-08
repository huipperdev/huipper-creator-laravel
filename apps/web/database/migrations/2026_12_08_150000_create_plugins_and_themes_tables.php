<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Platform Plugins Registry (Admin Plugin Manager)
        Schema::create('platform_plugins', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('slug', 96)->unique();
            $table->string('name', 120);
            $table->string('version', 32)->default('1.0.0');
            $table->string('author', 120)->default('Huipper Core');
            $table->string('category', 48)->default('extensions');
            $table->text('description')->nullable();
            $table->boolean('is_core')->default(false);
            $table->boolean('is_enabled')->default(false);
            $table->json('capabilities')->nullable();
            $table->json('settings')->nullable();
            $table->timestampTz('installed_at_utc')->useCurrent();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['category', 'is_enabled'], 'platform_plugins_cat_enabled_idx');
        });
        DB::statement("ALTER TABLE platform_plugins ADD CONSTRAINT platform_plugins_category_chk CHECK (category IN ('payments', 'media', 'seo', 'analytics', 'community', 'security', 'extensions'))");

        // 2. Platform Themes Registry (Admin Theme Manager)
        Schema::create('platform_themes', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('slug', 96)->unique();
            $table->string('name', 120);
            $table->string('version', 32)->default('1.0.0');
            $table->string('author', 120)->default('Huipper Design');
            $table->text('description')->nullable();
            $table->char('primary_hex', 7);
            $table->string('font_family', 96)->default('Inter, system-ui, sans-serif');
            $table->string('border_radius', 16)->default('12px');
            $table->string('layout_density', 24)->default('comfortable');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(false);
            $table->json('preview_tokens')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index('is_active', 'platform_themes_active_idx');
        });
        DB::statement("ALTER TABLE platform_themes ADD CONSTRAINT platform_themes_density_chk CHECK (layout_density IN ('compact', 'comfortable', 'spacious'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_themes');
        Schema::dropIfExists('platform_plugins');
    }
};
