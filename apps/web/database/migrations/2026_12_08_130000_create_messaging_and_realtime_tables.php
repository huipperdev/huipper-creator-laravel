<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extend creator_profiles with messaging & call policy settings (PRD Sections 16 & 17)
        Schema::table('creator_profiles', function (Blueprint $table): void {
            $table->boolean('allow_free_fan_messages')->default(true);
            $table->bigInteger('paid_message_send_price_minor')->nullable();
            $table->char('paid_message_currency', 3)->default('USD');
            $table->boolean('calls_enabled')->default(true);
            $table->string('calls_access_mode', 24)->default('subscribers');
        });
        DB::statement("ALTER TABLE creator_profiles ADD CONSTRAINT creator_profiles_calls_access_mode_chk CHECK (calls_access_mode IN ('all_followers', 'subscribers', 'disabled'))");

        // 1. Conversations (1:1 Fan <-> Creator)
        Schema::create('conversations', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('fan_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('creator_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('last_message_at_utc')->nullable();
            $table->unsignedInteger('fan_unread_count')->default(0);
            $table->unsignedInteger('creator_unread_count')->default(0);
            $table->boolean('fan_muted')->default(false);
            $table->boolean('creator_muted')->default(false);
            $table->boolean('is_locked_by_moderation')->default(false);
            $table->timestampsTz();

            $table->unique(['fan_user_id', 'creator_user_id'], 'conversations_fan_creator_uidx');
            $table->index(['fan_user_id', 'last_message_at_utc'], 'conversations_fan_recent_idx');
            $table->index(['creator_user_id', 'last_message_at_utc'], 'conversations_creator_recent_idx');
        });

        // 2. Messages (Idempotent via sender_user_id + client_message_uuid)
        Schema::create('messages', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('sender_user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('client_message_uuid');
            $table->string('message_type', 32)->default('text');
            $table->text('body')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->bigInteger('unlock_price_minor')->nullable();
            $table->char('unlock_currency', 3)->default('USD');
            $table->string('delivery_status', 32)->default('delivered');
            $table->timestampTz('deleted_at_utc')->nullable();
            $table->timestampsTz();

            $table->unique(['sender_user_id', 'client_message_uuid'], 'messages_sender_client_uuid_uidx');
            $table->index(['conversation_id', 'id'], 'messages_conversation_cursor_idx');
        });
        DB::statement("ALTER TABLE messages ADD CONSTRAINT messages_type_chk CHECK (message_type IN ('text', 'media', 'locked_creator_message', 'paid_fan_message', 'system'))");
        DB::statement("ALTER TABLE messages ADD CONSTRAINT messages_delivery_status_chk CHECK (delivery_status IN ('pending_payment', 'delivered', 'failed_refunded', 'deleted'))");

        // 3. Message Attachments
        Schema::create('message_attachments', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('message_id')->constrained('messages')->cascadeOnDelete();
            $table->foreignId('media_asset_id')->constrained('media_assets')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['message_id', 'sort_order'], 'message_attachments_msg_idx');
        });

        // 4. Paid Message Purchase Links (Mode A locked unlock & Mode B fan pay-to-send)
        Schema::create('message_purchase_links', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->foreignId('message_id')->constrained('messages')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('buyer_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('mode', 32);
            $table->boolean('non_guaranteed_reply_acknowledged')->default(false);
            $table->string('status', 32)->default('pending');
            $table->timestampsTz();

            $table->index(['message_id', 'buyer_user_id'], 'msg_purchase_links_msg_buyer_idx');
        });
        DB::statement("ALTER TABLE message_purchase_links ADD CONSTRAINT msg_purchase_links_mode_chk CHECK (mode IN ('unlock_creator_message', 'pay_to_send_fan_message'))");
        DB::statement("ALTER TABLE message_purchase_links ADD CONSTRAINT msg_purchase_links_status_chk CHECK (status IN ('pending', 'fulfilled', 'refunded', 'failed_compensated'))");

        // 5. Agora Live Sessions (PRD Section 17 — single-host, 60s reconnect window, moderator termination)
        Schema::create('live_sessions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('creator_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('access_mode', 24)->default('public');
            $table->string('status', 32)->default('live');
            $table->string('agora_channel_name', 96)->unique();
            $table->unsignedInteger('viewer_count_current')->default(0);
            $table->unsignedInteger('viewer_count_peak')->default(0);
            $table->timestampTz('started_at_utc')->nullable();
            $table->timestampTz('reconnect_deadline_utc')->nullable();
            $table->timestampTz('ended_at_utc')->nullable();
            $table->string('termination_reason', 255)->nullable();
            $table->foreignId('terminated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['status', 'started_at_utc'], 'live_sessions_status_idx');
            $table->index(['creator_user_id', 'status'], 'live_sessions_creator_status_idx');
        });
        DB::statement("ALTER TABLE live_sessions ADD CONSTRAINT live_sessions_access_mode_chk CHECK (access_mode IN ('public', 'followers', 'subscribers'))");
        DB::statement("ALTER TABLE live_sessions ADD CONSTRAINT live_sessions_status_chk CHECK (status IN ('scheduled', 'live', 'reconnecting', 'ended', 'terminated_by_moderator'))");

        // 6. Live Participants
        Schema::create('live_participants', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 16)->default('audience');
            $table->timestampTz('joined_at_utc')->useCurrent();
            $table->timestampTz('left_at_utc')->nullable();
            $table->timestampTz('kicked_at_utc')->nullable();

            $table->unique(['live_session_id', 'user_id'], 'live_participants_session_user_uidx');
        });
        DB::statement("ALTER TABLE live_participants ADD CONSTRAINT live_participants_role_chk CHECK (role IN ('host', 'audience'))");

        // 7. Live Chat Messages
        Schema::create('live_chat_messages', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('body', 500);
            $table->boolean('is_deleted')->default(false);
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['live_session_id', 'id'], 'live_chat_messages_session_idx');
        });

        // 8. Free 1:1 Audio/Video Call Sessions (PRD Section 17 — atomic state machine, 30s ring timeout, consent upgrade)
        Schema::create('call_sessions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('caller_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('callee_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('call_type', 16)->default('audio');
            $table->string('status', 24)->default('ringing');
            $table->string('agora_channel_name', 96)->unique();
            $table->foreignId('video_upgrade_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('video_upgrade_accepted_at_utc')->nullable();
            $table->timestampTz('ring_expires_at_utc');
            $table->timestampTz('started_at_utc')->nullable();
            $table->timestampTz('ended_at_utc')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->timestampsTz();

            $table->index(['conversation_id', 'created_at'], 'call_sessions_conv_idx');
        });
        DB::statement("ALTER TABLE call_sessions ADD CONSTRAINT call_sessions_type_chk CHECK (call_type IN ('audio', 'video'))");
        DB::statement("ALTER TABLE call_sessions ADD CONSTRAINT call_sessions_status_chk CHECK (status IN ('ringing', 'active', 'declined', 'missed', 'ended', 'terminated'))");
        // Prevent duplicate simultaneous ringing/active calls for the same caller or callee (PostgreSQL partial unique index; enforced atomically via lockForUpdate on MySQL)
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX call_sessions_one_active_caller_uidx ON call_sessions (caller_user_id) WHERE status IN ('ringing', 'active')");
            DB::statement("CREATE UNIQUE INDEX call_sessions_one_active_callee_uidx ON call_sessions (callee_user_id) WHERE status IN ('ringing', 'active')");
        }

        // 9. Call Participants
        Schema::create('call_participants', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('call_session_id')->constrained('call_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('joined_at_utc')->nullable();
            $table->timestampTz('left_at_utc')->nullable();

            $table->unique(['call_session_id', 'user_id'], 'call_participants_session_user_uidx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_participants');
        Schema::dropIfExists('call_sessions');
        Schema::dropIfExists('live_chat_messages');
        Schema::dropIfExists('live_participants');
        Schema::dropIfExists('live_sessions');
        Schema::dropIfExists('message_purchase_links');
        Schema::dropIfExists('message_attachments');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE creator_profiles DROP CONSTRAINT IF EXISTS creator_profiles_calls_access_mode_chk');
        }
        Schema::table('creator_profiles', function (Blueprint $table): void {
            $table->dropColumn([
                'allow_free_fan_messages',
                'paid_message_send_price_minor',
                'paid_message_currency',
                'calls_enabled',
                'calls_access_mode',
            ]);
        });
    }
};
