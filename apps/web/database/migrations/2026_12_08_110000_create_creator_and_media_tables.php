<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PRD Section 07 & 22: Content Categories
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->text('name');
            $table->string('slug', 191)->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestampsTz();
        });

        // PRD Section 10: Upload Sessions & Media Assets (Quarantine -> Scan -> Derivative -> Ready)
        Schema::create('upload_sessions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->text('purpose');
            $table->text('original_filename');
            $table->text('declared_mime');
            $table->unsignedBigInteger('expected_byte_size');
            $table->unsignedBigInteger('received_byte_size')->default(0);
            $table->char('expected_sha256', 64)->nullable();
            $table->text('temp_storage_path');
            $table->string('state', 191)->default('initiated')->index();
            $table->text('failure_reason')->nullable();
            $table->timestampTz('expires_at_utc')->index();
            $table->timestampTz('completed_at_utc')->nullable();
            $table->timestampsTz();

            $table->index(['owner_user_id', 'state']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE upload_sessions ADD CONSTRAINT upload_sessions_purpose_check CHECK (purpose IN ('post_image', 'post_video', 'story_photo', 'story_video', 'avatar', 'cover', 'verification_doc'))");
            DB::statement("ALTER TABLE upload_sessions ADD CONSTRAINT upload_sessions_state_check CHECK (state IN ('initiated', 'uploading', 'finalizing', 'completed', 'failed', 'expired', 'canceled'))");
        }

        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('upload_session_id')->nullable()->constrained('upload_sessions')->nullOnDelete();
            $table->text('purpose');
            $table->text('detected_mime');
            $table->text('media_kind'); // image | video | document
            $table->unsignedBigInteger('source_bytes');
            $table->unsignedBigInteger('derivative_bytes')->default(0);
            $table->char('sha256_checksum', 64);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->text('private_original_path');
            $table->text('private_derivative_path')->nullable();
            $table->text('public_teaser_path')->nullable();
            $table->text('captions_vtt_path')->nullable();
            $table->text('alt_text')->nullable();
            $table->boolean('exif_stripped')->default(false);
            $table->string('processing_state', 191)->default('quarantine')->index();
            $table->string('moderation_state', 191)->default('approved')->index();
            $table->text('failure_reason')->nullable();
            $table->timestampsTz();

            $table->index(['owner_user_id', 'processing_state']);
            $table->index('upload_session_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE media_assets ADD CONSTRAINT media_assets_kind_check CHECK (media_kind IN ('image', 'video', 'document'))");
            DB::statement("ALTER TABLE media_assets ADD CONSTRAINT media_assets_proc_state_check CHECK (processing_state IN ('quarantine', 'scanning', 'processing', 'ready', 'failed'))");
            DB::statement("ALTER TABLE media_assets ADD CONSTRAINT media_assets_mod_state_check CHECK (moderation_state IN ('pending', 'approved', 'quarantined', 'removed'))");
        }

        // PRD Section 07: Creator Profiles, Username Redirects, Onboarding Applications & Review Events
        Schema::create('creator_profiles', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('primary_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->text('headline')->nullable();
            $table->text('bio')->nullable();
            $table->foreignId('avatar_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->foreignId('cover_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->json('crop_focal_metadata')->nullable();
            $table->json('external_links')->nullable();
            $table->text('country_code')->nullable();
            $table->text('location_label')->nullable();
            $table->boolean('location_visible')->default(false);
            $table->string('profile_mode', 191)->default('free')->index();
            $table->string('message_policy', 191)->default('free_eligible');
            $table->string('call_policy', 191)->default('off');
            $table->boolean('is_verified_badge')->default(false);
            $table->text('verification_badge_note')->nullable();
            $table->string('payout_onboarding_status', 191)->default('not_started');
            $table->boolean('is_featured')->default(false)->index();
            $table->unsignedInteger('followers_count')->default(0);
            $table->unsignedInteger('posts_count')->default(0);
            $table->timestampsTz();

            $table->index('primary_category_id');
            $table->index('avatar_media_id');
            $table->index('cover_media_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE creator_profiles ADD CONSTRAINT creator_profiles_mode_check CHECK (profile_mode IN ('free', 'subscription'))");
            DB::statement("ALTER TABLE creator_profiles ADD CONSTRAINT creator_profiles_msg_policy_check CHECK (message_policy IN ('off', 'free_eligible', 'subscribers_only', 'paid_sending'))");
            DB::statement("ALTER TABLE creator_profiles ADD CONSTRAINT creator_profiles_call_policy_check CHECK (call_policy IN ('off', 'approved_contacts', 'subscribers_only'))");
            DB::statement("ALTER TABLE creator_profiles ADD CONSTRAINT creator_profiles_payout_status_check CHECK (payout_onboarding_status IN ('not_started', 'pending', 'eligible', 'restricted'))");
        }

        Schema::create('creator_username_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('old_username_normalized', 191)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');

            $table->index('user_id');
        });

        Schema::create('creator_applications', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->text('requested_display_name');
            $table->text('requested_username');
            $table->text('bio');
            $table->char('country_code', 2);
            $table->foreignId('verification_evidence_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('status', 191)->default('submitted')->index();
            $table->text('latest_reviewer_feedback')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at_utc');
            $table->timestampTz('reviewed_at_utc')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'status']);
            $table->index('category_id');
            $table->index('verification_evidence_media_id');
            $table->index('reviewed_by_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE creator_applications ADD CONSTRAINT creator_applications_status_check CHECK (status IN ('draft', 'submitted', 'changes_requested', 'approved', 'rejected'))");
        }

        Schema::create('creator_review_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_application_id')->constrained('creator_applications')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision');
            $table->text('reason');
            $table->timestampTz('created_at');

            $table->index('creator_application_id');
            $table->index('actor_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_review_events');
        Schema::dropIfExists('creator_applications');
        Schema::dropIfExists('creator_username_redirects');
        Schema::dropIfExists('creator_profiles');
        Schema::dropIfExists('media_assets');
        Schema::dropIfExists('upload_sessions');
        Schema::dropIfExists('categories');
    }
};
