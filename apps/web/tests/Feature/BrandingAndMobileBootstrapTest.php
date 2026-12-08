<?php

namespace Tests\Feature;

use App\Domains\Configuration\Models\MobileClient;
use App\Domains\Configuration\Services\MobileAppConnectionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandingAndMobileBootstrapTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_HEADERS = [
        'X-Mobile-Client-Key' => 'cp_pub_local_default_client',
    ];

    public function test_bootstrap_supports_etag_conditional_caching_and_grants_zero_private_access(): void
    {
        $first = $this->withHeaders(self::CLIENT_HEADERS)
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.config_version', 1)
            ->assertJsonPath('data.branding.primary_hex', '#0F766E');

        $etag = (string) $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        // Verify no secrets appear anywhere in bootstrap payload
        $rawJson = (string) $first->getContent();
        $this->assertStringNotContainsString((string) config('app.key'), $rawJson);
        $this->assertStringNotContainsString('mfa_secret', $rawJson);

        // Conditional If-None-Match returns 304 Not Modified
        $this->withHeaders(array_merge(self::CLIENT_HEADERS, [
            'If-None-Match' => $etag,
        ]))->get('/api/v1/bootstrap')->assertStatus(304);

        // Public client key alone cannot access private user endpoint (/api/v1/me)
        $this->withHeaders(self::CLIENT_HEADERS)
            ->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_publishing_two_primary_colors_propagates_rejects_stale_edits_and_rolls_back(): void
    {
        $owner = User::factory()->ownerAdmin()->create();

        // Publish Color 1: Royal Blue (#1D4ED8)
        $this->actingAs($owner)->post('/admin/branding/publish', [
            'app_name' => 'Creator Hub Live',
            'default_page_title' => 'Creator Hub Live — Memberships',
            'meta_description' => 'Subscribe to creators, unlock posts, and join live streams.',
            'primary_hex' => '#1D4ED8',
            'support_email' => 'help@creatorhub.example',
            'support_url' => '/support',
            'footer_text' => '© 2026 Creator Hub Live',
            'change_note' => 'Switch to royal blue accent',
            'expected_version' => 1,
        ])->assertRedirect();

        // Publish Color 2: Warm Rust (#9A3412)
        $this->actingAs($owner)->post('/admin/branding/publish', [
            'app_name' => 'Creator Hub Live',
            'default_page_title' => 'Creator Hub Live — Memberships',
            'meta_description' => 'Subscribe to creators, unlock posts, and join live streams.',
            'primary_hex' => '#9A3412',
            'support_email' => 'help@creatorhub.example',
            'support_url' => '/support',
            'footer_text' => '© 2026 Creator Hub Live',
            'change_note' => 'Switch to warm rust accent',
            'expected_version' => 2,
        ])->assertRedirect();

        // Stale concurrent edit supplying expected_version=1 must fail
        $this->actingAs($owner)
            ->from('/admin/branding')
            ->post('/admin/branding/publish', [
                'app_name' => 'Stale Edit',
                'default_page_title' => 'Stale Edit Title',
                'meta_description' => 'Stale description attempt.',
                'primary_hex' => '#0F766E',
                'support_email' => 'help@creatorhub.example',
                'support_url' => '/support',
                'footer_text' => '© 2026 Creator Hub Live',
                'expected_version' => 1,
            ])
            ->assertSessionHasErrors('expected_version');

        // Mobile bootstrap immediately reflects v3 (#9A3412) and public SSR HTML injects --cp-primary: #9A3412
        $this->withHeaders(self::CLIENT_HEADERS)
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.config_version', 3)
            ->assertJsonPath('data.branding.primary_hex', '#9A3412');

        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('--cp-primary: #9A3412;', (string) $homeHtml);

        // Rollback to v2 (#1D4ED8) publishes monotonic v4
        $this->actingAs($owner)->post('/admin/branding/rollback/2', [
            'reason' => 'Reverting to royal blue after review',
        ])->assertRedirect();

        $this->withHeaders(self::CLIENT_HEADERS)
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.config_version', 4)
            ->assertJsonPath('data.branding.primary_hex', '#1D4ED8');
    }

    public function test_mobile_client_key_rotation_overlap_and_revocation(): void
    {
        $owner = User::factory()->ownerAdmin()->create();
        /** @var MobileAppConnectionService $service */
        $service = app(MobileAppConnectionService::class);

        $staging = $service->generateProfile($owner, [
            'name' => 'Staging Flutter Build',
            'environment' => 'staging',
            'website_origin' => 'https://staging.creatorplatform.example',
        ]);

        $oldKey = $staging->client_key;
        $rotated = $service->rotateKey($owner, $staging, 24, 'Routine key rotation');
        $newKey = $rotated->client_key;

        $this->assertNotSame($oldKey, $newKey);

        // Both oldKey (within 24h overlap) and newKey succeed
        $this->withHeaders(['X-Mobile-Client-Key' => $oldKey])
            ->getJson('/api/v1/bootstrap')
            ->assertOk();
        $this->withHeaders(['X-Mobile-Client-Key' => $newKey])
            ->getJson('/api/v1/bootstrap')
            ->assertOk();

        // Revocation blocks both immediately
        $service->revoke($owner, $rotated, 'Decommissioned build');
        $this->withHeaders(['X-Mobile-Client-Key' => $newKey])
            ->getJson('/api/v1/bootstrap')
            ->assertUnauthorized();
        $this->withHeaders(['X-Mobile-Client-Key' => $oldKey])
            ->getJson('/api/v1/bootstrap')
            ->assertUnauthorized();
    }
}
