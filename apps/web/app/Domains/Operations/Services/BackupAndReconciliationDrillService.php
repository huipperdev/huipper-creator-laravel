<?php

namespace App\Domains\Operations\Services;

use App\Domains\Commerce\Models\Order;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\Operations\Models\BackupReconciliationDrill;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PRD Section 31 & INT-13: Backup/Restore & Webhook-Replay Ledger Reconciliation Drill.
 */
final readonly class BackupAndReconciliationDrillService
{
    public function __construct(
        private LedgerService $ledger,
        private AuditLogger $auditLogger,
    ) {}

    public function runReconciliationDrill(User $admin, string $drillType, string $reason): BackupReconciliationDrill
    {
        if (! $admin->hasStaffCapability('finance') && ! $admin->hasStaffCapability('integrations')) {
            throw new AuthorizationException('Finance or Integrations capability is required to run reconciliation drills.');
        }

        $safeType = in_array($drillType, ['backup_restore', 'webhook_replay_reconciliation'], true)
            ? $drillType
            : 'webhook_replay_reconciliation';

        // 1. Verify double-entry trial balance across all active ledger currencies
        $currencies = DB::table('ledger_accounts')->distinct()->pluck('currency')->all();
        if ($currencies === []) {
            $currencies = ['USD'];
        }

        $allBalanced = true;
        $currencyBalances = [];
        foreach ($currencies as $currency) {
            $tb = $this->ledger->trialBalance((string) $currency);
            $currencyBalances[(string) $currency] = $tb;
            if (! $tb['balanced']) {
                $allBalanced = false;
            }
        }

        // 2. Verify every paid order has a corresponding balanced journal entry
        $paidOrdersCount = Order::query()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->count();
        $unmatchedOrders = DB::table('orders')
            ->whereIn('status', ['paid', 'partially_refunded', 'refunded'])
            ->whereNotExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('journal_entries')
                    ->whereColumn('journal_entries.reference_id', 'orders.id')
                    ->where('journal_entries.reference_type', 'order');
            })
            ->count();

        // 3. Verify webhook replay deduplication constraint atomically (INT-13)
        $probeEventId = 'drill_probe_'.strtolower(Str::random(12));
        $firstInsert = DB::table('provider_webhook_events')->insertOrIgnore([
            'provider' => 'sandbox_web',
            'environment' => 'sandbox',
            'provider_event_id' => $probeEventId,
            'event_type' => 'drill.replay_probe',
            'payload' => json_encode(['drill' => true]),
            'processing_status' => 'processed',
            'received_at_utc' => now()->utc(),
            'processed_at_utc' => now()->utc(),
        ]);
        $duplicateInsert = DB::table('provider_webhook_events')->insertOrIgnore([
            'provider' => 'sandbox_web',
            'environment' => 'sandbox',
            'provider_event_id' => $probeEventId,
            'event_type' => 'drill.replay_probe',
            'payload' => json_encode(['drill' => true]),
            'processing_status' => 'processed',
            'received_at_utc' => now()->utc(),
            'processed_at_utc' => now()->utc(),
        ]);
        DB::table('provider_webhook_events')->where('provider_event_id', $probeEventId)->delete();

        $duplicateBlocked = ($firstInsert === 1 && $duplicateInsert === 0);
        $passed = $allBalanced && $unmatchedOrders === 0 && $duplicateBlocked;

        $drill = BackupReconciliationDrill::query()->create([
            'executed_by_user_id' => $admin->id,
            'drill_type' => $safeType,
            'status' => $passed ? 'passed' : 'failed',
            'ledger_balanced' => $allBalanced,
            'duplicate_webhook_blocked' => $duplicateBlocked,
            'orders_checked' => $paidOrdersCount,
            'notes' => trim($reason),
            'metrics' => [
                'unmatched_paid_orders' => $unmatchedOrders,
                'currency_balances' => $currencyBalances,
            ],
            'executed_at_utc' => now()->utc(),
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'operations.reconciliation_drill_executed',
            targetType: 'backup_reconciliation_drill',
            targetPublicId: $drill->public_id,
            reason: $reason,
            afterState: [
                'status' => $drill->status,
                'ledger_balanced' => $allBalanced,
                'duplicate_webhook_blocked' => $duplicateBlocked,
                'orders_checked' => $paidOrdersCount,
            ],
        );

        return $drill;
    }
}
