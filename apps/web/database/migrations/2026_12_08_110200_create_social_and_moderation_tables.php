<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PRD Section 08 & 27: Social Graph (Follows, Likes, Bookmarks, 1-Level Comments)
        Schema::create('follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follower_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('creator_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['follower_user_id', 'creator_user_id']);
            $table->index('creator_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE follows ADD CONSTRAINT follows_no_self_follow_check CHECK (follower_user_id <> creator_user_id)');
        }

        Schema::create('post_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['user_id', 'post_id']);
            $table->index('post_id');
        });

        Schema::create('post_bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['user_id', 'post_id']);
            $table->index('post_id');
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('parent_comment_id')->nullable()->constrained('comments')->restrictOnDelete();
            $table->text('body');
            $table->string('state', 191)->default('visible')->index();
            $table->timestampTz('edited_at_utc')->nullable();
            $table->timestampTz('deleted_at_utc')->nullable();
            $table->foreignId('removed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('removal_reason')->nullable();
            $table->timestampsTz();

            $table->index(['post_id', 'parent_comment_id', 'id']);
            $table->index('author_user_id');
            $table->index('removed_by_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE comments ADD CONSTRAINT comments_state_check CHECK (state IN ('visible', 'deleted_by_author', 'removed_by_creator', 'removed_by_moderator'))");
        }

        // PRD Section 22 & 29: Unified Moderation Reports, Actions & Appeals
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('reporter_user_id')->constrained('users')->restrictOnDelete();
            $table->string('target_type', 191); // creator_profile | post | story | comment
            $table->string('target_public_id', 191);
            $table->unsignedInteger('target_version')->default(1);
            $table->text('reason_code');
            $table->text('details')->nullable();
            $table->string('priority', 191)->default('normal');
            $table->string('status', 191)->default('open');
            $table->foreignId('assigned_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution_outcome')->nullable();
            $table->text('resolution_reason')->nullable();
            $table->timestampTz('sla_due_at_utc')->index();
            $table->timestampTz('resolved_at_utc')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'priority', 'sla_due_at_utc'], 'reports_queue_idx');
            $table->index(['target_type', 'target_public_id']);
            $table->index('reporter_user_id');
            $table->index('assigned_admin_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_target_type_check CHECK (target_type IN ('creator_profile', 'post', 'story', 'comment', 'message', 'live_session'))");
            DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_priority_check CHECK (priority IN ('critical', 'urgent', 'normal'))");
            DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_status_check CHECK (status IN ('open', 'in_review', 'actioned', 'dismissed'))");
        }

        Schema::create('moderation_actions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('report_id')->nullable()->constrained('reports')->nullOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('target_type', 191);
            $table->string('target_public_id', 191);
            $table->text('action_taken'); // approve | quarantine | remove | restore | restrict_user | dismiss
            $table->text('reason');
            $table->json('evidence_snapshot')->nullable();
            $table->timestampTz('created_at');

            $table->index(['target_type', 'target_public_id']);
            $table->index('report_id');
            $table->index('actor_user_id');
        });

        Schema::create('moderation_appeals', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('moderation_action_id')->constrained('moderation_actions')->restrictOnDelete();
            $table->foreignId('appellant_user_id')->constrained('users')->restrictOnDelete();
            $table->text('appeal_statement');
            $table->string('status', 191)->default('pending')->index();
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_reason')->nullable();
            $table->timestampTz('reviewed_at_utc')->nullable();
            $table->timestampsTz();

            $table->index('moderation_action_id');
            $table->index('appellant_user_id');
            $table->index('reviewer_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE moderation_appeals ADD CONSTRAINT moderation_appeals_status_check CHECK (status IN ('pending', 'upheld', 'overturned'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_appeals');
        Schema::dropIfExists('moderation_actions');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('post_bookmarks');
        Schema::dropIfExists('post_likes');
        Schema::dropIfExists('follows');
    }
};
