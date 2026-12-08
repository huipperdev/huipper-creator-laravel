<?php

namespace Tests\Feature;

use App\Domains\Configuration\Services\BrandingService;
use App\Domains\Operations\Models\PlatformPlugin;
use App\Domains\Operations\Models\PlatformTheme;
use App\Domains\Operations\Services\PluginAndThemeManagerService;
use App\Domains\Realtime\Services\AgoraRtcService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PluginAndThemeManagerTest extends TestCase
{
    use RefreshDatabase;

    private function createStaff(bool $isOwnerAdmin): User
    {
        $user = new User([
            'email' => strtolower(Str::random(10)).'@example.com',
            'username' => 'adm'.strtolower(Str::random(7)),
            'display_name' => $isOwnerAdmin ? 'Owner Admin' : 'Limited Staff',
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

    public function test_plugin_manager_lifecycle_and_core_protection(): void
    {
        $owner = $this->createStaff(true);
        $limited = $this->createStaff(false);
        $manager = app(PluginAndThemeManagerService::class);
        $manager->ensureDefaultPlugins();

        // Limited staff without 'settings' capability is blocked
        try {
            $manager->installPlugin($limited, ['name' => 'Rogue Plugin', 'category' => 'extensions'], 'Unauthorized attempt');
            $this->fail('Expected AuthorizationException for missing settings capability.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // Core plugin cannot be uninstalled
        $corePlugin = PlatformPlugin::query()->where('is_core', true)->firstOrFail();
        try {
            $manager->uninstallPlugin($owner, $corePlugin, 'Try uninstalling core');
            $this->fail('Expected ValidationException when uninstalling core plugin.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Install, enable, configure, and uninstall custom plugin
        $custom = $manager->installPlugin($owner, [
            'name' => 'Custom Webhook Relay',
            'category' => 'extensions',
            'author' => 'Huipper Partner',
            'description' => 'Relays custom creator events.',
        ], 'Install partner extension');

        $this->assertFalse($custom->is_enabled);

        $enabled = $manager->togglePlugin($owner, $custom, true, 'Enable webhook relay');
        $this->assertTrue($enabled->is_enabled);

        $configured = $manager->updatePluginSettings($owner, $enabled, ['retries' => 3], 'Set retry count');
        $this->assertSame(3, $configured->settings['retries']);

        $manager->uninstallPlugin($owner, $configured, 'Cleanup after pilot');
        $this->assertDatabaseMissing('platform_plugins', ['id' => $custom->id]);

        // Runtime enforcement: disabling seo-sitemap-pro toggles /sitemap.xml 200 -> 404
        $sitemapPlugin = PlatformPlugin::query()->where('slug', 'seo-sitemap-pro')->firstOrFail();
        $this->get('/sitemap.xml')->assertOk()->assertSee('<urlset', false);
        $manager->togglePlugin($owner, $sitemapPlugin, false, 'Disable sitemap for maintenance');
        $this->get('/sitemap.xml')->assertNotFound();

        // Runtime enforcement: disabling agora-live-hd blocks creator live session start
        $agoraPlugin = PlatformPlugin::query()->where('slug', 'agora-live-hd')->firstOrFail();
        $manager->togglePlugin($owner, $agoraPlugin, false, 'Pause live streaming');
        $creator = new User([
            'email' => 'live_test@example.com',
            'username' => 'live_test_cr',
            'display_name' => 'Live Creator',
            'password' => 'StrongPass!123',
            'primary_role' => 'creator',
            'account_state' => 'active',
            'creator_review_state' => 'approved',
            'email_verified_at' => now()->utc(),
        ]);
        $creator->save();
        try {
            app(AgoraRtcService::class)->startLiveSession($creator, 'Blocked Live', 'public');
            $this->fail('Expected AuthorizationException when agora-live-hd plugin is disabled.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_theme_manager_creation_live_activation_and_system_protection(): void
    {
        $owner = $this->createStaff(true);
        $manager = app(PluginAndThemeManagerService::class);
        $branding = app(BrandingService::class);
        $branding->bootstrapDefaultConfiguration();
        $manager->ensureDefaultThemes();

        // Create a custom WCAG AA theme preset
        $custom = $manager->createTheme($owner, [
            'name' => 'Royal Cobalt',
            'primary_hex' => '#1D4ED8',
            'layout_density' => 'comfortable',
            'description' => 'High-contrast cobalt theme.',
        ], 'Create custom pilot theme');

        $this->assertFalse($custom->is_active);
        $this->assertSame('#1D4ED8', $custom->primary_hex);

        // Activating the theme publishes live to BrandConfiguration AND injects live CSS vars + data-density into HTML
        $activated = $manager->activateTheme($owner, $custom, 'Switch platform to Royal Cobalt');
        $this->assertTrue($activated->is_active);
        $this->assertSame('#1D4ED8', $branding->activeConfiguration()->primary_hex);
        $this->get('/')
            ->assertOk()
            ->assertSee('data-density="comfortable"', false)
            ->assertSee('--cp-radius: 12px', false);

        // Active theme cannot be deleted
        try {
            $manager->deleteTheme($owner, $activated, 'Cannot delete live theme');
            $this->fail('Expected ValidationException when deleting active theme.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Activate a system theme, then delete the now-inactive custom theme cleanly
        $systemTheme = PlatformTheme::query()->where('is_system', true)->firstOrFail();
        $manager->activateTheme($owner, $systemTheme, 'Revert to system theme');
        $manager->deleteTheme($owner, $custom->fresh(), 'Delete unused custom theme');
        $this->assertDatabaseMissing('platform_themes', ['id' => $custom->id]);
    }
}
