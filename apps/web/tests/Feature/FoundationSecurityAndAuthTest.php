<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\StaffPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FoundationSecurityAndAuthTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_HEADERS = [
        'X-Mobile-Client-Key' => 'cp_pub_local_default_client',
    ];

    public function test_mobile_fan_registration_records_consents_and_prevents_email_enumeration(): void
    {
        $response = $this->withHeaders(self::CLIENT_HEADERS)->postJson('/api/v1/auth/register', [
            'display_name' => 'Nadia Islam',
            'username' => 'Nadia_CreatorFan',
            'email' => 'Nadia@Example.test',
            'password' => 'SecurePass#2026',
            'password_confirmation' => 'SecurePass#2026',
            'age_confirmed' => true,
            'terms_accepted' => true,
            'marketing_opt_in' => false,
            'device_name' => 'Redmi Note 13',
            'platform' => 'android',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.primary_role', 'fan')
            ->assertJsonPath('data.user.account_state', 'unverified');

        $user = User::query()->where('username_normalized', 'nadia_creatorfan')->firstOrFail();
        $this->assertSame('nadia@example.test', $user->email_normalized);
        $this->assertSame(4, $user->consents()->count());

        // Forgot-password returns identical status/shape for registered and unregistered addresses
        $resKnown = $this->withHeaders(self::CLIENT_HEADERS)
            ->postJson('/api/v1/auth/forgot-password', ['email' => 'nadia@example.test'])
            ->assertOk();
        $resUnknown = $this->withHeaders(self::CLIENT_HEADERS)
            ->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody_999@example.test'])
            ->assertOk();

        $this->assertSame($resKnown->json('data.message'), $resUnknown->json('data.message'));
    }

    public function test_staff_admin_cannot_authenticate_on_mobile_api_surface(): void
    {
        $admin = User::factory()->ownerAdmin()->create([
            'email' => 'owner@example.test',
            'password' => Hash::make('AdminPass#2026!'),
        ]);

        $this->withHeaders(self::CLIENT_HEADERS)->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'AdminPass#2026!',
            'device_name' => 'iPhone 16',
            'platform' => 'ios',
        ])->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_device_idor_tampering_is_denied_without_data_leakage(): void
    {
        $aliceRegister = $this->withHeaders(self::CLIENT_HEADERS)->postJson('/api/v1/auth/register', [
            'display_name' => 'Alice',
            'username' => 'alice_fan',
            'email' => 'alice@example.test',
            'password' => 'SecurePass#2026',
            'password_confirmation' => 'SecurePass#2026',
            'age_confirmed' => true,
            'terms_accepted' => true,
        ])->assertCreated();

        $bobRegister = $this->withHeaders(self::CLIENT_HEADERS)->postJson('/api/v1/auth/register', [
            'display_name' => 'Bob',
            'username' => 'bob_fan',
            'email' => 'bob@example.test',
            'password' => 'SecurePass#2026',
            'password_confirmation' => 'SecurePass#2026',
            'age_confirmed' => true,
            'terms_accepted' => true,
        ])->assertCreated();

        $aliceDeviceId = (string) $aliceRegister->json('data.device_public_id');
        $bobToken = (string) $bobRegister->json('data.access_token');

        // Bob tries to revoke Alice's device ID (INT-07)
        $this->withHeaders(array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$bobToken,
        ]))->deleteJson("/api/v1/devices/{$aliceDeviceId}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_deny_by_default_staff_capabilities_and_suspension_revokes_tokens_with_audit(): void
    {
        $limitedStaff = User::factory()->staffAdmin()->create();
        StaffPermission::query()->create([
            'user_id' => $limitedStaff->id,
            'capability' => 'users',
            'reason' => 'User support specialist',
            'created_at' => now()->utc(),
        ]);

        // Limited staff with only 'users' cannot access 'settings' (branding) or 'integrations' (mobile-app)
        $this->actingAs($limitedStaff)->get('/admin/branding')->assertForbidden();
        $this->actingAs($limitedStaff)->get('/admin/mobile-app')->assertForbidden();
        $this->actingAs($limitedStaff)->get('/admin/users')->assertOk();

        // Register a fan with an active mobile token, then suspend via admin workflow
        $fanReg = $this->withHeaders(self::CLIENT_HEADERS)->postJson('/api/v1/auth/register', [
            'display_name' => 'Target Fan',
            'username' => 'target_fan',
            'email' => 'target@example.test',
            'password' => 'SecurePass#2026',
            'password_confirmation' => 'SecurePass#2026',
            'age_confirmed' => true,
            'terms_accepted' => true,
        ])->assertCreated();

        $fanToken = (string) $fanReg->json('data.access_token');
        $fanPublicId = (string) $fanReg->json('data.user.public_id');

        $this->actingAs($limitedStaff)
            ->post("/admin/users/{$fanPublicId}/suspend", [
                'reason' => 'Confirmed abusive harassment violation',
            ])
            ->assertRedirect();

        // Token is immediately revoked in DB and denied on API
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.user_suspended',
            'target_public_id' => $fanPublicId,
        ]);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());

        $this->app['auth']->forgetGuards();

        $this->withHeaders(array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$fanToken,
        ]))->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_last_owner_admin_cannot_be_suspended_and_idempotency_key_enforces_payload_hash(): void
    {
        $owner = User::factory()->ownerAdmin()->create();

        $this->actingAs($owner)
            ->from('/admin/users')
            ->post("/admin/users/{$owner->public_id}/suspend", [
                'reason' => 'Attempting accidental self-lockout',
            ])
            ->assertSessionHasErrors('reason');

        $this->assertSame('active', $owner->fresh()?->account_state);

        // Test Idempotency-Key payload mismatch rejection on /api/v1/account/deletion-request
        $fan = User::factory()->create(['password' => Hash::make('FanSecret#2026')]);
        $token = $fan->createToken('Android')->plainTextToken;

        $headers = array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$token,
            'Idempotency-Key' => 'idem-delete-key-00001',
        ]);

        // First call with wrong password produces 422 validation response stored under key
        $this->withHeaders($headers)->postJson('/api/v1/account/deletion-request', [
            'current_password' => 'WrongPassword123',
            'reason' => 'Reason A',
        ])->assertStatus(422);

        // Reusing same Idempotency-Key with a DIFFERENT payload must fail with IDEMPOTENCY_PAYLOAD_MISMATCH
        $this->withHeaders($headers)->postJson('/api/v1/account/deletion-request', [
            'current_password' => 'WrongPassword123',
            'reason' => 'Mutated Reason B',
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'IDEMPOTENCY_PAYLOAD_MISMATCH');
    }
}
