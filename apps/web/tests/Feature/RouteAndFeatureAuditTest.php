<?php

namespace Tests\Feature;

use App\Domains\Engagement\Services\NotificationAndSupportService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RouteAndFeatureAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_public_workspace_and_admin_web_routes_render_without_errors(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('username', 'platform_admin')->firstOrFail();
        $creator = User::query()->where('username', 'aria_creates')->firstOrFail();
        $fan = User::query()->where('username', 'rafiul_fan')->firstOrFail();

        // 1. Public & Auth surfaces
        foreach (['/', '/discover', '/c/aria_creates', '/terms', '/privacy', '/community-rules', '/support', '/account-deletion', '/login', '/register', '/forgot-password'] as $path) {
            $this->get($path)->assertOk();
        }

        // Verify live CMS revision propagates to public web /terms page
        app(NotificationAndSupportService::class)->publishCmsRevision(
            $admin,
            'terms',
            'Terms of Service - Audited',
            'Updated live CMS policy text.',
            'Audit verification'
        );
        $this->get('/terms')->assertOk()->assertSee('Terms of Service - Audited');

        // 2. Fan Workspace surfaces
        $this->actingAs($fan);
        foreach (['/feed', '/library', '/subscriptions', '/purchases', '/messages', '/live', '/referrals', '/notifications', '/support-center', '/creator/apply', '/settings'] as $path) {
            $this->get($path)->assertOk();
        }
        // Non-staff fan must be denied /admin
        $this->get('/admin')->assertForbidden();

        // 3. Creator Studio & Earnings surfaces
        $this->actingAs($creator);
        foreach (['/studio', '/studio/audience', '/studio/earnings'] as $path) {
            $this->get($path)->assertOk();
        }

        // 4. Isolated Web Admin Panel surfaces (all 17 admin sections)
        $this->actingAs($admin);
        foreach ([
            '/admin',
            '/admin/users',
            '/admin/creators',
            '/admin/posts',
            '/admin/stories',
            '/admin/categories',
            '/admin/moderation',
            '/admin/communications',
            '/admin/commerce',
            '/admin/payouts',
            '/admin/referrals',
            '/admin/support-cms',
            '/admin/branding',
            '/admin/themes',
            '/admin/plugins',
            '/admin/analytics',
            '/admin/system',
            '/admin/integrations',
            '/admin/mobile-app',
            '/admin/staff-security',
            '/admin/audit-logs',
        ] as $path) {
            $this->get($path)->assertOk();
        }
    }
}
