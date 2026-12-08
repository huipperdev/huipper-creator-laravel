<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Encrypted Integration Secrets & Test-Connection Registry (PRD Section 23 & 29)
        Schema::create('integration_configs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('provider_key', 48)->unique();
            $table->string('display_name', 120);
            $table->string('environment', 24)->default('sandbox');
            $table->boolean('enabled')->default(true);
            $table->jsonb('public_config')->default(DB::raw("'{}'::jsonb"));
            $table->text('encrypted_secrets')->nullable();
            $table->string('secret_fingerprint', 32)->nullable();
            $table->timestampTz('last_tested_at_utc')->nullable();
            $table->string('last_test_status', 16)->default('never');
            $table->string('last_test_message', 255)->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE integration_configs ADD CONSTRAINT integration_configs_env_chk CHECK (environment IN ('sandbox', 'production'))");
        DB::statement("ALTER TABLE integration_configs ADD CONSTRAINT integration_configs_test_status_chk CHECK (last_test_status IN ('never', 'ok', 'failed'))");

        // 2. Permissioned Formula-Safe Async CSV Export Jobs (PRD Section 25 & INT-12)
        Schema::create('export_jobs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('requested_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('export_type', 48);
            $table->string('required_capability', 32);
            $table->jsonb('filters')->default(DB::raw("'{}'::jsonb"));
            $table->string('status', 24)->default('queued');
            $table->unsignedInteger('row_count')->default(0);
            $table->string('file_disk_path', 255)->nullable();
            $table->char('sha256_checksum', 64)->nullable();
            $table->timestampTz('completed_at_utc')->nullable();
            $table->timestampTz('expires_at_utc')->nullable();
            $table->timestampsTz();

            $table->index(['requested_by_user_id', 'created_at'], 'export_jobs_requester_idx');
        });
        DB::statement("ALTER TABLE export_jobs ADD CONSTRAINT export_jobs_type_chk CHECK (export_type IN ('orders_ledger', 'creator_payouts', 'user_directory', 'audit_trail'))");
        DB::statement("ALTER TABLE export_jobs ADD CONSTRAINT export_jobs_status_chk CHECK (status IN ('queued', 'processing', 'completed', 'failed'))");

        // 3. Backup/Restore & Webhook-Replay Reconciliation Drills (PRD Section 31 & INT-13)
        Schema::create('backup_reconciliation_drills', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('executed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('drill_type', 48);
            $table->string('status', 16);
            $table->boolean('ledger_balanced')->default(false);
            $table->boolean('duplicate_webhook_blocked')->default(false);
            $table->unsignedInteger('orders_checked')->default(0);
            $table->text('notes')->nullable();
            $table->jsonb('metrics')->default(DB::raw("'{}'::jsonb"));
            $table->timestampTz('executed_at_utc')->useCurrent();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE backup_reconciliation_drills ADD CONSTRAINT backup_drills_type_chk CHECK (drill_type IN ('backup_restore', 'webhook_replay_reconciliation'))");
        DB::statement("ALTER TABLE backup_reconciliation_drills ADD CONSTRAINT backup_drills_status_chk CHECK (status IN ('passed', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_reconciliation_drills');
        Schema::dropIfExists('export_jobs');
        Schema::dropIfExists('integration_configs');
    }
};
