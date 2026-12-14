<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('creator_profiles', function (Blueprint $table): void {
            if (! Schema::hasColumn('creator_profiles', 'paid_send_subscriber_exempt')) {
                $table->boolean('paid_send_subscriber_exempt')->default(true)->after('paid_message_currency');
            }
        });

        Schema::table('live_sessions', function (Blueprint $table): void {
            if (! Schema::hasColumn('live_sessions', 'chat_disabled')) {
                $table->boolean('chat_disabled')->default(false)->after('status');
            }
            if (! Schema::hasColumn('live_sessions', 'scheduled_for_utc')) {
                $table->timestampTz('scheduled_for_utc')->nullable()->after('started_at_utc');
            }
        });
    }

    public function down(): void
    {
        Schema::table('creator_profiles', function (Blueprint $table): void {
            if (Schema::hasColumn('creator_profiles', 'paid_send_subscriber_exempt')) {
                $table->dropColumn('paid_send_subscriber_exempt');
            }
        });

        Schema::table('live_sessions', function (Blueprint $table): void {
            $cols = array_filter(['chat_disabled', 'scheduled_for_utc'], fn (string $c): bool => Schema::hasColumn('live_sessions', $c));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
