<?php

namespace Tests\Feature;

use App\Domains\Operations\Services\AnalyticsAndExportService;
use App\Domains\Operations\Services\BackupAndReconciliationDrillService;
use App\Domains\Operations\Services\IntegrationSecretsService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsHardeningAndDrillsTest extends TestCase
{
    use RefreshDatabase;

    private function createStaff(bool $isOwnerAdmin, string $displayName = 'Ops Admin'): User
    {
        $user = new User([
            'email' => strtolower(Str::random(10)).'@example.com',
            'username' => 'ops'.strtolower(Str::random(7)),
            'display_name' => $displayName,
            'password' => 'StrongPass!123',
            'primary_role' => 'fan',
            'account_state' => 'active',
            'creator_review_state' => 'not_applied',
            'email_verified_at' => now()->utc(),
        ]);
        $user->is_staff_admin = true;
        $user->is_owner_admin = $isOwnerAdmin;
        $user->save();

        return $user;
    }

    public function test_int12_permissioned_formula_safe_csv_exports(): void
    {
        $owner = $this->createStaff(true);
        $limitedStaff = $this->createStaff(false);
        $formulaUser = $this->createStaff(false, "=CMD|' /C calc'!A0");

        $analytics = app(AnalyticsAndExportService::class);

        // Staff without finance capability cannot export orders_ledger
        try {
            $analytics->generateExport($limitedStaff, 'orders_ledger', 'Unauthorized finance export attempt');
            $this->fail('Expected AuthorizationException for missing finance capability.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // Owner generates user_directory export; formula-injection payload must be escaped with leading apostrophe
        $job = $analytics->generateExport($owner, 'user_directory', 'Quarterly compliance audit');
        $this->assertSame('completed', $job->status);
        $this->assertNotNull($job->sha256_checksum);

        $csv = $analytics->readExportCsv($owner, $job);
        $this->assertStringContainsString("'=CMD|' /C calc'!A0", $csv);
        $this->assertStringNotContainsString(",=CMD|", $csv);

        // Limited staff still cannot download an export they lack capability for
        try {
            $analytics->readExportCsv($limitedStaff, $job);
            $this->fail('Expected AuthorizationException on unauthorized export download.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $overview = $analytics->buildExecutiveOverview();
        $this->assertTrue($overview['ledger_balanced']);
        $this->assertGreaterThanOrEqual(3, $overview['total_users']);
        $this->assertNotEmpty($formulaUser->public_id);
    }

    public function test_encrypted_integration_secrets_never_leak_and_test_connection(): void
    {
        $owner = $this->createStaff(true);
        $integrations = app(IntegrationSecretsService::class);

        $rawSecret = 'sk_live_super_secret_9876543210';
        $updated = $integrations->updateIntegration($owner, 'stripe', [
            'environment' => 'production',
            'enabled' => true,
            'secret_key' => $rawSecret,
        ], 'Rotate Stripe production key');

        $this->assertNotSame($rawSecret, $updated->encrypted_secrets);
        $this->assertSame('****3210', $updated->secret_fingerprint);

        $safe = $integrations->serializeSafe($updated);
        $this->assertArrayNotHasKey('encrypted_secrets', $safe);
        $this->assertStringNotContainsString($rawSecret, json_encode($safe));

        // Audit logs must never contain raw secret
        $auditDump = json_encode(DB::table('audit_logs')->get()->all());
        $this->assertStringNotContainsString($rawSecret, (string) $auditDump);

        $tested = $integrations->testConnection($owner, 'stripe');
        $this->assertSame('ok', $tested->last_test_status);
    }

    public function test_int13_reconciliation_drill_and_security_hardening_headers(): void
    {
        $owner = $this->createStaff(true);
        $drill = app(BackupAndReconciliationDrillService::class)->runReconciliationDrill(
            $owner,
            'webhook_replay_reconciliation',
            'Pre-launch staging reconciliation drill'
        );

        $this->assertSame('passed', $drill->status);
        $this->assertTrue($drill->ledger_balanced);
        $this->assertTrue($drill->duplicate_webhook_blocked);

        // Verify baseline OWASP security hardening headers on HTTP responses
        $this->get('/')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
