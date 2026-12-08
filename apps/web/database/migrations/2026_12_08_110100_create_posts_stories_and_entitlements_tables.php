<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PRD Section 09: Posts, Post Versions, Post Media, and Entitlements
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->text('caption')->nullable();
            $table->text('teaser_text')->nullable();
            $table->json('tags')->nullable();
            $table->string('access_mode', 191)->default('public_free')->index();
            $table->unsignedBigInteger('ppv_price_minor')->nullable();
            $table->char('ppv_currency', 3)->default('USD');
            $table->boolean('comments_enabled')->default(true);
            $table->string('state', 191)->default('draft')->index();
            $table->unsignedInteger('current_version')->default(1);
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->unsignedInteger('bookmarks_count')->default(0);
            $table->boolean('has_purchases')->default(false);
            $table->timestampTz('scheduled_for_utc')->nullable()->index();
            $table->timestampTz('published_at_utc')->nullable();
            $table->timestampTz('archived_at_utc')->nullable();
            $table->text('moderation_note')->nullable();
            $table->timestampsTz();

            // PRD Section 27: Index feed by creator/status/published_at/id
            $table->index(['creator_user_id', 'state', 'published_at_utc', 'id'], 'posts_creator_feed_idx');
            $table->index(['state', 'published_at_utc', 'id'], 'posts_global_feed_idx');
            $table->index('category_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_access_mode_check CHECK (access_mode IN ('public_free', 'followers_free', 'subscribers', 'ppv'))");
            DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_state_check CHECK (state IN ('draft', 'uploading', 'processing', 'review', 'scheduled', 'published', 'archived', 'quarantined', 'removed', 'delete_requested'))");
        }

        Schema::create('post_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->text('caption')->nullable();
            $table->text('access_mode');
            $table->unsignedBigInteger('ppv_price_minor')->nullable();
            $table->json('media_asset_ids');
            $table->foreignId('edited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['post_id', 'version']);
            $table->index('edited_by_user_id');
        });

        Schema::create('post_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('media_asset_id')->constrained('media_assets')->restrictOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_thumbnail')->default(false);

            $table->unique(['post_id', 'media_asset_id']);
            $table->index(['post_id', 'position']);
            $table->index('media_asset_id');
        });

        // PRD Section 11: 24h Expiring Stories + 30-Day Private Creator Archive
        Schema::create('stories', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('media_asset_id')->constrained('media_assets')->restrictOnDelete();
            $table->text('caption')->nullable();
            $table->string('access_mode', 191)->default('public_free');
            $table->string('state', 191)->default('published')->index();
            $table->unsignedInteger('views_count')->default(0);
            $table->timestampTz('published_at_utc');
            $table->timestampTz('expires_at_utc')->index();
            $table->timestampTz('archive_until_utc')->nullable()->index();
            $table->boolean('retained_for_moderation')->default(false);
            $table->timestampsTz();

            $table->index(['creator_user_id', 'state', 'expires_at_utc']);
            $table->index('media_asset_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE stories ADD CONSTRAINT stories_access_mode_check CHECK (access_mode IN ('public_free', 'followers_free', 'subscribers'))");
            DB::statement("ALTER TABLE stories ADD CONSTRAINT stories_state_check CHECK (state IN ('processing', 'published', 'expired', 'archived', 'quarantined', 'removed', 'deleted'))");
        }

        Schema::create('story_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('story_id')->constrained('stories')->cascadeOnDelete();
            $table->foreignId('viewer_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('viewed_at_utc');

            $table->unique(['story_id', 'viewer_user_id']);
            $table->index('viewer_user_id');
        });

        // PRD Section 09, 12, 27: Authoritative Entitlements table (used by M2 access enforcement and M3 billing)
        Schema::create('entitlements', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->string('grant_type', 191); // subscription | ppv_post | locked_message
            $table->string('scope_type', 191); // creator | post | message
            $table->unsignedBigInteger('scope_id');
            $table->string('source_provider', 191);
            $table->string('source_transaction_ref', 191);
            $table->string('status', 191)->default('active')->index();
            $table->timestampTz('starts_at_utc');
            $table->timestampTz('expires_at_utc')->nullable()->index();
            $table->timestampTz('revoked_at_utc')->nullable();
            $table->text('revoke_reason')->nullable();
            $table->timestampsTz();

            $table->unique(['source_provider', 'source_transaction_ref', 'scope_type', 'scope_id'], 'entitlements_source_scope_unique');
            $table->index(['user_id', 'creator_user_id', 'grant_type', 'status'], 'entitlements_user_creator_idx');
            $table->index(['user_id', 'scope_type', 'scope_id', 'status'], 'entitlements_user_scope_idx');
            $table->index('creator_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE entitlements ADD CONSTRAINT entitlements_grant_type_check CHECK (grant_type IN ('subscription', 'ppv_post', 'locked_message'))");
            DB::statement("ALTER TABLE entitlements ADD CONSTRAINT entitlements_scope_type_check CHECK (scope_type IN ('creator', 'post', 'message'))");
            DB::statement("ALTER TABLE entitlements ADD CONSTRAINT entitlements_status_check CHECK (status IN ('active', 'grace', 'expired', 'revoked', 'refunded'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlements');
        Schema::dropIfExists('story_views');
        Schema::dropIfExists('stories');
        Schema::dropIfExists('post_media');
        Schema::dropIfExists('post_versions');
        Schema::dropIfExists('posts');
    }
};
