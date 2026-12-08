<?php

namespace App\Http\Controllers\Web\Admin;

use App\Domains\Configuration\Models\MobileClient;
use App\Domains\Operations\Models\BackupReconciliationDrill;
use App\Domains\Operations\Models\ExportJob;
use App\Domains\Operations\Models\IntegrationConfig;
use App\Domains\Operations\Services\AnalyticsAndExportService;
use App\Domains\Operations\Services\BackupAndReconciliationDrillService;
use App\Domains\Operations\Services\IntegrationSecretsService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class AdminOperationsController extends Controller
{
    public function __construct(
        private readonly AnalyticsAndExportService $analytics,
        private readonly IntegrationSecretsService $integrations,
        private readonly BackupAndReconciliationDrillService $drills,
    ) {}

    public function analytics(): Response
    {
        $exports = ExportJob::query()
            ->with('requester:id,username')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (ExportJob $j): array => [
                'public_id' => $j->public_id,
                'export_type' => $j->export_type,
                'required_capability' => $j->required_capability,
                'status' => $j->status,
                'row_count' => $j->row_count,
                'requester_username' => $j->requester?->username ?? 'staff',
                'completed_at_utc' => $j->completed_at_utc?->utc()->toIso8601String(),
            ]);

        $recentDrills = BackupReconciliationDrill::query()
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (BackupReconciliationDrill $d): array => [
                'public_id' => $d->public_id,
                'drill_type' => $d->drill_type,
                'status' => $d->status,
                'ledger_balanced' => $d->ledger_balanced,
                'duplicate_webhook_blocked' => $d->duplicate_webhook_blocked,
                'orders_checked' => $d->orders_checked,
                'executed_at_utc' => $d->executed_at_utc?->utc()->toIso8601String(),
            ]);

        return Inertia::render('Admin/Analytics', [
            'overview' => $this->analytics->buildExecutiveOverview(),
            'exports' => $exports,
            'drills' => $recentDrills,
        ]);
    }

    public function generateExport(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'export_type' => ['required', 'string', 'in:orders_ledger,creator_payouts,user_directory,audit_trail'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $this->analytics->generateExport($request->user(), $data['export_type'], $data['reason']);

        return back()->with('success', 'Formula-safe CSV export generated and logged.');
    }

    public function downloadExport(Request $request, ExportJob $exportJob): HttpResponse
    {
        $csv = $this->analytics->readExportCsv($request->user(), $exportJob);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$exportJob->export_type}_{$exportJob->public_id}.csv\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function runDrill(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'drill_type' => ['required', 'string', 'in:backup_restore,webhook_replay_reconciliation'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $drill = $this->drills->runReconciliationDrill($request->user(), $data['drill_type'], $data['reason']);

        return back()->with(
            $drill->status === 'passed' ? 'success' : 'error',
            "Reconciliation drill {$drill->public_id} finished: {$drill->status}."
        );
    }

    public function integrations(): Response
    {
        $this->integrations->ensureDefaultProviders();

        $providers = IntegrationConfig::query()
            ->orderBy('provider_key')
            ->get()
            ->map(fn (IntegrationConfig $c): array => $this->integrations->serializeSafe($c));

        $mobileClients = MobileClient::query()
            ->orderByDesc('id')
            ->limit(10)
            ->get(['public_id', 'name', 'environment', 'status', 'min_android_build', 'min_ios_build']);

        return Inertia::render('Admin/Integrations', [
            'providers' => $providers,
            'mobileClients' => $mobileClients,
        ]);
    }

    public function updateIntegration(Request $request, string $providerKey): RedirectResponse
    {
        $data = $request->validate([
            'environment' => ['required', 'string', 'in:sandbox,production'],
            'enabled' => ['required', 'boolean'],
            'secret_key' => ['nullable', 'string', 'min:8', 'max:512'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $this->integrations->updateIntegration($request->user(), $providerKey, $data, $data['reason']);

        return back()->with('success', "Integration '{$providerKey}' updated securely.");
    }

    public function testIntegration(Request $request, string $providerKey): RedirectResponse
    {
        $cfg = $this->integrations->testConnection($request->user(), $providerKey);

        return back()->with(
            $cfg->last_test_status === 'ok' ? 'success' : 'error',
            $cfg->last_test_message ?? 'Test completed.'
        );
    }
}
