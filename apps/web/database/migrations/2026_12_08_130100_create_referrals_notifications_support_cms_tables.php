<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Referral Programs (PRD Section 18 — P0 non-cash rewards only)
        Schema::create('referral_programs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('code', 48)->unique();
            $table->string('name', 120);
            $table->string('status', 24)->default('active');
            $table->unsignedSmallInteger('attribution_window_days')->default(30);
            $table->bigInteger('min_qualifying_order_minor')->default(500);
            $table->string('reward_type', 32)->default('bonus_access_days');
            $table->unsignedInteger('reward_value')->default(7);
            $table->unsignedInteger('max_rewards_per_referrer')->default(25);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE referral_programs ADD CONSTRAINT referral_programs_status_chk CHECK (status IN ('active', 'paused'))");
        DB::statement("ALTER TABLE referral_programs ADD CONSTRAINT referral_programs_reward_type_chk CHECK (reward_type IN ('bonus_access_days', 'platform_badge', 'promo_credit_noncash'))");

        // 2. Referral Codes
        Schema::create('referral_codes', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('program_id')->constrained('referral_programs')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->unsignedInteger('clicks_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        // 3. Referral Attributions (Strictly 1 attribution per invitee_user_id)
        Schema::create('referral_attributions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('program_id')->constrained('referral_programs')->cascadeOnDelete();
            $table->foreignId('referral_code_id')->constrained('referral_codes')->cascadeOnDelete();
            $table->foreignId('referrer_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invitee_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->timestampTz('attributed_at_utc')->useCurrent();
            $table->timestampTz('expires_at_utc');
            $table->string('status', 24)->default('attributed');
            $table->jsonb('fraud_flags')->default(DB::raw("'[]'::jsonb"));
            $table->timestampsTz();

            $table->index(['referrer_user_id', 'status'], 'referral_attributions_referrer_idx');
        });
        DB::statement("ALTER TABLE referral_attributions ADD CONSTRAINT referral_attributions_status_chk CHECK (status IN ('attributed', 'qualified', 'rewarded', 'reversed', 'rejected_fraud'))");

        // 4. Referral Qualifying Events
        Schema::create('referral_qualifying_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('attribution_id')->constrained('referral_attributions')->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('USD');
            $table->string('status', 24)->default('qualified');
            $table->timestampTz('qualified_at_utc')->useCurrent();
            $table->timestampTz('reversed_at_utc')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE referral_qualifying_events ADD CONSTRAINT referral_qualifying_events_status_chk CHECK (status IN ('qualified', 'reversed'))");

        // 5. Referral Rewards (Non-cash P0 rewards)
        Schema::create('referral_rewards', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('attribution_id')->constrained('referral_attributions')->cascadeOnDelete();
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reward_type', 32);
            $table->unsignedInteger('reward_value');
            $table->string('status', 24)->default('granted');
            $table->timestampTz('granted_at_utc')->useCurrent();
            $table->timestampTz('revoked_at_utc')->nullable();
            $table->string('revoke_reason', 255)->nullable();
            $table->timestampsTz();

            $table->index(['recipient_user_id', 'status'], 'referral_rewards_recipient_idx');
        });
        DB::statement("ALTER TABLE referral_rewards ADD CONSTRAINT referral_rewards_status_chk CHECK (status IN ('granted', 'revoked'))");

        // 6. Notifications (PRD Section 19 — cross-device unread convergence)
        Schema::create('notifications', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('category', 24)->default('system');
            $table->string('title', 160);
            $table->text('body');
            $table->string('action_url', 255)->nullable();
            $table->jsonb('payload')->default(DB::raw("'{}'::jsonb"));
            $table->timestampTz('read_at_utc')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['user_id', 'read_at_utc', 'id'], 'notifications_user_unread_idx');
        });
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_category_chk CHECK (category IN ('social', 'commerce', 'messaging', 'live_call', 'moderation', 'system'))");

        // 7. Branded Email Templates (Escaped dynamic placeholders)
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('template_key', 64)->unique();
            $table->string('subject', 180);
            $table->text('body_html');
            $table->text('body_text');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        // 8. Support Tickets (PRD Section 19 & 20 — IDOR-protected)
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('category', 32)->default('other');
            $table->string('subject', 180);
            $table->string('status', 24)->default('open');
            $table->string('priority', 16)->default('normal');
            $table->foreignId('assigned_staff_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('related_order_public_id', 26)->nullable();
            $table->timestampTz('resolved_at_utc')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'status'], 'support_tickets_user_status_idx');
            $table->index(['status', 'priority', 'created_at'], 'support_tickets_queue_idx');
        });
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_category_chk CHECK (category IN ('billing', 'account', 'messaging_refund', 'safety', 'technical', 'other'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_status_chk CHECK (status IN ('open', 'in_progress', 'waiting_on_user', 'resolved', 'closed'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_priority_chk CHECK (priority IN ('low', 'normal', 'high', 'urgent'))");

        // 9. Support Ticket Replies
        Schema::create('support_ticket_replies', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_internal_note')->default(false);
            $table->text('body');
            $table->timestampsTz();

            $table->index(['ticket_id', 'id'], 'support_ticket_replies_ticket_idx');
        });

        // 10. Versioned CMS Pages (Terms, Privacy, Community Rules, Help, Account Deletion)
        Schema::create('cms_pages', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('slug', 64)->unique();
            $table->string('title', 160);
            $table->text('body_markdown');
            $table->string('status', 16)->default('published');
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('published_at_utc')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE cms_pages ADD CONSTRAINT cms_pages_status_chk CHECK (status IN ('draft', 'published'))");

        // 11. CMS Page Revisions
        Schema::create('cms_page_revisions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('cms_page_id')->constrained('cms_pages')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('title', 160);
            $table->text('body_markdown');
            $table->foreignId('editor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('change_reason', 255)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['cms_page_id', 'version'], 'cms_page_revisions_page_ver_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_page_revisions');
        Schema::dropIfExists('cms_pages');
        Schema::dropIfExists('support_ticket_replies');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('referral_rewards');
        Schema::dropIfExists('referral_qualifying_events');
        Schema::dropIfExists('referral_attributions');
        Schema::dropIfExists('referral_codes');
        Schema::dropIfExists('referral_programs');
    }
};
