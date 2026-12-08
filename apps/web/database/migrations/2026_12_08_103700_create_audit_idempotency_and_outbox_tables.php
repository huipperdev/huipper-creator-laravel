<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PRD Section 02 & 29: append-only audit log with redacted before/after snapshots
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('actor_role');
            $table->text('action')->index();
            $table->text('target_type');
            $table->text('target_public_id')->nullable();
            $table->text('reason')->nullable();
            $table->jsonb('before_state')->nullable();
            $table->jsonb('after_state')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('request_id')->nullable();
            $table->timestampTz('created_at')->index();

            $table->index(['target_type', 'target_public_id']);
            $table->index('actor_user_id');
        });

        // PRD Section 28: scoped Idempotency-Key persistence (7+ day financial retention)
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('operation');
            $table->text('idempotency_key');
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->jsonb('response_body')->nullable();
            $table->timestampTz('locked_until')->nullable();
            $table->timestampTz('expires_at')->index();
            $table->timestampsTz();

            $table->unique(['actor_user_id', 'operation', 'idempotency_key']);
        });

        // PRD Section 14, 26, 28: transactional outbox for durable post-commit async processing
        Schema::create('outbox_events', function (Blueprint $table) {
            $table->id();
            $table->char('event_id', 26)->unique();
            $table->text('event_type')->index();
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->text('aggregate_type');
            $table->text('aggregate_public_id');
            $table->text('actor_public_id')->nullable();
            $table->text('correlation_id')->index();
            $table->jsonb('payload');
            $table->text('status')->default('pending')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('available_at')->index();
            $table->timestampTz('published_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestampTz('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE outbox_events ADD CONSTRAINT outbox_events_status_check CHECK (status IN ('pending', 'processing', 'published', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('audit_logs');
    }
};
