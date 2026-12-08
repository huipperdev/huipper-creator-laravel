<?php

namespace App\Domains\Operations\Services;

use App\Domains\Commerce\Models\Order;
use App\Domains\Engagement\Models\SupportTicket;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\ModerationSupport\Models\Report;
use App\Domains\Operations\Models\ExportJob;
use App\Domains\Payout\Models\PayoutRequest;
use App\Domains\Realtime\Models\LiveSession;
use App\Domains\Subscription\Models\Subscription;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * PRD Sections 21, 25 & INT-12:
 * Executive/Cohort Analytics + Permissioned, Formula-Safe CSV Exports.
 */
final readonly class AnalyticsAndExportService
{
    private const EXPORT_CAPABILITY_MAP = [
        'orders_ledger' => 'finance',
        'creator_payouts' => 'finance',
        'user_directory' => 'users',
        'audit_trail' => 'audit_read',
    ];

    public function __construct(
        private LedgerService $ledger,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function buildExecutiveOverview(): array
    {
        $since30d = now()->utc()->subDays(30);

        $gmv30dMinor = (int) Order::query()
            ->whereIn('status', ['paid', 'partially_refunded'])
            ->where('paid_at_utc', '>=', $since30d)
            ->sum('gross_amount_minor');

        $platformRev30dMinor = (int) Order::query()
            ->whereIn('status', ['paid', 'partially_refunded'])
            ->where('paid_at_utc', '>=', $since30d)
            ->sum('platform_commission_minor');

        $activeSubs = Subscription::query()
            ->whereIn('subscriptions.status', ['active', 'grace', 'canceled_at_period_end'])
            ->join('subscription_plan_versions', 'subscriptions.plan_version_id', '=', 'subscription_plan_versions.id')
            ->get(['subscription_plan_versions.interval', 'subscription_plan_versions.price_minor']);

        $mrrMinor = 0;
        foreach ($activeSubs as $sub) {
            $mrrMinor += $sub->interval === 'weekly'
                ? (int) round(((int) $sub->price_minor) * 4.333)
                : (int) $sub->price_minor;
        }

        $trialBalance = $this->ledger->trialBalance('USD');

        return [
            'total_users' => User::query()->count(),
            'approved_creators' => User::query()->where('creator_review_state', 'approved')->count(),
            'active_subscriptions' => $activeSubs->count(),
            'estimated_mrr_minor' => $mrrMinor,
            'gmv_30d_minor' => $gmv30dMinor,
            'platform_revenue_30d_minor' => $platformRev30dMinor,
            'pending_payouts_count' => PayoutRequest::query()->whereIn('status', ['requested', 'under_review', 'approved'])->count(),
            'open_moderation_reports' => Report::query()->whereIn('status', ['open', 'in_review'])->count(),
            'open_support_tickets' => SupportTicket::query()->whereIn('status', ['open', 'in_progress'])->count(),
            'active_live_streams' => LiveSession::query()->whereIn('status', ['live', 'reconnecting'])->count(),
            'ledger_balanced' => (bool) $trialBalance['balanced'],
            'ledger_total_debits_minor' => (int) $trialBalance['total_debits_minor'],
            'ledger_total_credits_minor' => (int) $trialBalance['total_credits_minor'],
        ];
    }

    /**
     * Formula-injection sanitizer (PRD Section 25 & INT-12).
     */
    public function escapeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $str = "'".$str;
        }

        return $str;
    }

    /**
     * Generates a permission-checked, formula-safe CSV export stored in private disk.
     */
    public function generateExport(User $staff, string $exportType, string $reason): ExportJob
    {
        if (! isset(self::EXPORT_CAPABILITY_MAP[$exportType])) {
            throw ValidationException::withMessages(['export_type' => ['Unsupported export type.']]);
        }

        $requiredCap = self::EXPORT_CAPABILITY_MAP[$exportType];
        if (! $staff->hasStaffCapability($requiredCap)) {
            throw new AuthorizationException("Staff capability '{$requiredCap}' is required for '{$exportType}' exports.");
        }

        $job = ExportJob::query()->create([
            'requested_by_user_id' => $staff->id,
            'export_type' => $exportType,
            'required_capability' => $requiredCap,
            'status' => 'processing',
        ]);

        [$headers, $rows] = $this->collectRows($exportType);

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers);
        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn ($v) => $this->escapeCsvCell($v), $row));
        }
        rewind($stream);
        $csvContent = stream_get_contents($stream) ?: '';
        fclose($stream);

        $diskPath = "private/exports/{$job->public_id}.csv";
        Storage::disk('local')->put($diskPath, $csvContent);

        $job->update([
            'status' => 'completed',
            'row_count' => count($rows),
            'file_disk_path' => $diskPath,
            'sha256_checksum' => hash('sha256', $csvContent),
            'completed_at_utc' => now()->utc(),
            'expires_at_utc' => now()->utc()->addHours(24),
        ]);

        $this->auditLogger->record(
            actor: $staff,
            action: 'operations.export_generated',
            targetType: 'export_job',
            targetPublicId: $job->public_id,
            reason: $reason,
            afterState: ['export_type' => $exportType, 'row_count' => count($rows)],
        );

        return $job->fresh() ?? $job;
    }

    public function readExportCsv(User $staff, ExportJob $job): string
    {
        if (! $staff->hasStaffCapability($job->required_capability)) {
            throw new AuthorizationException("Staff capability '{$job->required_capability}' is required to download this export.");
        }

        if ($job->status !== 'completed' || $job->file_disk_path === null || ! Storage::disk('local')->exists($job->file_disk_path)) {
            throw ValidationException::withMessages(['export' => ['Export file is unavailable or expired.']]);
        }

        return (string) Storage::disk('local')->get($job->file_disk_path);
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function collectRows(string $exportType): array
    {
        return match ($exportType) {
            'orders_ledger' => [
                ['order_public_id', 'product_type', 'provider', 'status', 'currency', 'gross_minor', 'commission_minor', 'creator_net_minor', 'paid_at_utc'],
                Order::query()->orderByDesc('id')->limit(2000)->get()->map(fn (Order $o) => [
                    $o->public_id, $o->product_type, $o->provider, $o->status, $o->currency,
                    $o->gross_amount_minor, $o->platform_commission_minor, $o->creator_net_minor,
                    $o->paid_at_utc?->utc()->toIso8601String() ?? '',
                ])->all(),
            ],
            'creator_payouts' => [
                ['payout_public_id', 'creator_user_id', 'currency', 'amount_minor', 'status', 'requested_at_utc', 'paid_at_utc'],
                PayoutRequest::query()->orderByDesc('id')->limit(2000)->get()->map(fn (PayoutRequest $p) => [
                    $p->public_id, $p->creator_user_id, $p->currency, $p->amount_minor, $p->status,
                    $p->created_at?->utc()->toIso8601String() ?? '', $p->paid_at_utc?->utc()->toIso8601String() ?? '',
                ])->all(),
            ],
            'user_directory' => [
                ['user_public_id', 'username', 'display_name', 'primary_role', 'account_state', 'creator_review_state', 'created_at_utc'],
                User::query()->orderByDesc('id')->limit(2000)->get()->map(fn (User $u) => [
                    $u->public_id, $u->username, $u->display_name, $u->primary_role,
                    $u->account_state, $u->creator_review_state, $u->created_at?->utc()->toIso8601String() ?? '',
                ])->all(),
            ],
            'audit_trail' => [
                ['audit_public_id', 'action', 'target_type', 'target_public_id', 'reason', 'created_at_utc'],
                DB::table('audit_logs')->orderByDesc('id')->limit(2000)->get()->map(fn ($a) => [
                    $a->public_id, $a->action, $a->target_type, $a->target_public_id, $a->reason, $a->created_at,
                ])->all(),
            ],
            default => [[], []],
        };
    }
}
