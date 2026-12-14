<?php

namespace App\Console\Commands;

use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Identity\Models\AccountDeletionRequest;
use App\Domains\Identity\Models\UserDevice;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * PRD Sections 06 & 29: Executes matured account deletion requests by erasing personal PII
 * while strictly preserving immutable financial orders, ledger journals, payouts, moderation & audit logs.
 */
class PurgeDeletedAccountsCommand extends Command
{
    protected $signature = 'accounts:purge-deleted';

    protected $description = 'Anonymizes matured scheduled account deletion requests while preserving financial/audit records';

    public function handle(AuditLogger $auditLogger): int
    {
        $due = AccountDeletionRequest::query()
            ->where('status', 'scheduled')
            ->where('scheduled_purge_at', '<=', now()->utc())
            ->orderBy('id')
            ->limit(100)
            ->get();

        $purged = 0;

        foreach ($due as $req) {
            DB::transaction(function () use ($req, $auditLogger, &$purged): void {
                $user = User::query()->where('id', $req->user_id)->lockForUpdate()->first();
                if ($user === null) {
                    $req->update(['status' => 'completed', 'processed_at' => now()->utc()]);

                    return;
                }

                $suffix = strtolower(substr($user->public_id, -10));
                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
                UserDevice::query()->where('user_id', $user->id)->update([
                    'revoked_at' => now()->utc(),
                    'push_token' => null,
                    'ip_address' => null,
                    'user_agent' => null,
                ]);

                $user->update([
                    'display_name' => 'Deleted User',
                    'username' => "deleted_{$suffix}",
                    'email' => "deleted_{$suffix}@deleted.invalid",
                    'pending_email' => null,
                    'pending_email_token_hash' => null,
                    'pending_email_expires_at' => null,
                    'mfa_enabled' => false,
                    'mfa_secret_encrypted' => null,
                    'mfa_recovery_codes_encrypted' => null,
                    'support_notes' => null,
                    'account_state' => 'deleted',
                    'deleted_at' => now()->utc(),
                ]);

                CreatorProfile::query()->where('user_id', $user->id)->update([
                    'headline' => null,
                    'bio' => null,
                    'location_label' => null,
                    'location_visible' => false,
                    'external_links' => [],
                    'is_featured' => false,
                ]);

                $req->update([
                    'status' => 'completed',
                    'processed_at' => now()->utc(),
                ]);

                $auditLogger->record(
                    actor: null,
                    action: 'account.deletion_purged',
                    targetType: 'user',
                    targetPublicId: $user->public_id,
                    reason: 'Matured scheduled account deletion executed; financial/audit records retained',
                );

                $purged++;
            });
        }

        $this->info("Purged {$purged} matured account deletion request(s).");

        return self::SUCCESS;
    }
}
