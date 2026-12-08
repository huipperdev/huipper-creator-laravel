<?php

namespace App\Domains\Operations\Services;

use App\Domains\Configuration\Services\BrandingService;
use App\Domains\Configuration\Services\BrandTokenGenerator;
use App\Domains\Operations\Models\PlatformPlugin;
use App\Domains\Operations\Models\PlatformTheme;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin Plugin Manager & Theme Manager domain service.
 * Every privileged mutation enforces staff 'settings' capability and writes an immutable audit log.
 */
final readonly class PluginAndThemeManagerService
{
    public function __construct(
        private BrandingService $brandingService,
        private BrandTokenGenerator $tokenGenerator,
        private AuditLogger $auditLogger,
        private PluginRuntimeRegistry $runtimeRegistry,
    ) {}

    public function ensureDefaultPlugins(): void
    {
        $defaults = [
            [
                'slug' => 'stripe-connect-pro',
                'name' => 'Stripe Connect Express & Webhooks',
                'version' => '2.4.0',
                'author' => 'Huipper Core',
                'category' => 'payments',
                'description' => 'Handles web subscriptions, PPV checkout, automated payouts, and signed webhook reconciliation.',
                'is_core' => true,
                'is_enabled' => true,
                'capabilities' => ['checkout.web', 'webhooks.stripe', 'payouts.connect'],
                'settings' => ['auto_capture' => true, 'webhook_tolerance_sec' => 300],
            ],
            [
                'slug' => 'agora-live-hd',
                'name' => 'Agora Live Streaming & 1:1 Calls',
                'version' => '1.8.2',
                'author' => 'Huipper Core',
                'category' => 'media',
                'description' => 'Server-signed 5-minute RTC tokens for creator live streams and free 1:1 audio/video calls.',
                'is_core' => true,
                'is_enabled' => true,
                'capabilities' => ['rtc.live', 'rtc.calls', 'moderation.terminate'],
                'settings' => ['token_ttl_seconds' => 300, 'max_bitrate_kbps' => 2500],
            ],
            [
                'slug' => 'watermark-guard',
                'name' => 'Dynamic Media Watermark Guard',
                'version' => '1.3.0',
                'author' => 'Huipper Security',
                'category' => 'security',
                'description' => 'Applies subtle viewer-bound watermark overlays and EXIF stripping on subscriber media derivatives.',
                'is_core' => false,
                'is_enabled' => true,
                'capabilities' => ['media.exif_strip', 'media.watermark'],
                'settings' => ['opacity' => 0.18, 'position' => 'bottom_right'],
            ],
            [
                'slug' => 'seo-sitemap-pro',
                'name' => 'SEO Sitemap & OpenGraph Booster',
                'version' => '1.2.1',
                'author' => 'Huipper Growth',
                'category' => 'seo',
                'description' => 'Generates dynamic XML sitemaps, canonical tags, and rich OpenGraph cards for public creator profiles.',
                'is_core' => false,
                'is_enabled' => true,
                'capabilities' => ['seo.sitemap', 'seo.opengraph'],
                'settings' => ['include_discover' => true, 'noindex_private' => true],
            ],
            [
                'slug' => 'creator-analytics-pro',
                'name' => 'Creator Cohort & Retention Insights',
                'version' => '1.1.0',
                'author' => 'Huipper Analytics',
                'category' => 'analytics',
                'description' => 'Adds 30/60/90-day subscriber retention curves and churn alerts to Creator Studio.',
                'is_core' => false,
                'is_enabled' => false,
                'capabilities' => ['analytics.cohorts', 'analytics.churn_alerts'],
                'settings' => ['weekly_digest_email' => true],
            ],
            [
                'slug' => 'discord-role-sync',
                'name' => 'Discord Subscriber Role Sync',
                'version' => '1.0.4',
                'author' => 'Community Extensions',
                'category' => 'community',
                'description' => 'Automatically grants and revokes creator Discord server roles based on active subscription status.',
                'is_core' => false,
                'is_enabled' => false,
                'capabilities' => ['community.discord_sync'],
                'settings' => ['sync_interval_minutes' => 10],
            ],
        ];

        foreach ($defaults as $p) {
            PlatformPlugin::query()->firstOrCreate(
                ['slug' => $p['slug']],
                $p
            );
        }
    }

    /**
     * @param  array{name: string, slug?: string, version?: string, author?: string, category: string, description?: string, settings?: array<string, mixed>}  $input
     */
    public function installPlugin(User $admin, array $input, string $reason): PlatformPlugin
    {
        $this->assertSettingsCapability($admin);

        $slug = Str::slug((string) ($input['slug'] ?? $input['name']));
        if ($slug === '' || PlatformPlugin::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => ['A plugin with this slug is already installed or invalid.']]);
        }

        $plugin = PlatformPlugin::query()->create([
            'slug' => $slug,
            'name' => trim($input['name']),
            'version' => trim((string) ($input['version'] ?? '1.0.0')),
            'author' => trim((string) ($input['author'] ?? 'Custom Extension')),
            'category' => $input['category'],
            'description' => trim((string) ($input['description'] ?? '')),
            'is_core' => false,
            'is_enabled' => false,
            'capabilities' => ['custom.extension'],
            'settings' => $input['settings'] ?? [],
            'installed_at_utc' => now()->utc(),
            'updated_by_user_id' => $admin->id,
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'plugins.installed',
            targetType: 'platform_plugin',
            targetPublicId: $plugin->public_id,
            reason: $reason,
            afterState: ['slug' => $plugin->slug, 'version' => $plugin->version],
        );

        $this->runtimeRegistry->forgetCache();

        return $plugin;
    }

    public function togglePlugin(User $admin, PlatformPlugin $plugin, bool $enabled, string $reason): PlatformPlugin
    {
        $this->assertSettingsCapability($admin);

        $before = ['is_enabled' => $plugin->is_enabled];
        $plugin->update([
            'is_enabled' => $enabled,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: $enabled ? 'plugins.enabled' : 'plugins.disabled',
            targetType: 'platform_plugin',
            targetPublicId: $plugin->public_id,
            reason: $reason,
            beforeState: $before,
            afterState: ['is_enabled' => $enabled],
        );

        $this->runtimeRegistry->forgetCache();

        return $plugin->fresh() ?? $plugin;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public function updatePluginSettings(User $admin, PlatformPlugin $plugin, array $settings, string $reason): PlatformPlugin
    {
        $this->assertSettingsCapability($admin);

        $plugin->update([
            'settings' => $settings,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'plugins.settings_updated',
            targetType: 'platform_plugin',
            targetPublicId: $plugin->public_id,
            reason: $reason,
            afterState: ['slug' => $plugin->slug, 'settings_keys' => array_keys($settings)],
        );

        $this->runtimeRegistry->forgetCache();

        return $plugin->fresh() ?? $plugin;
    }

    public function uninstallPlugin(User $admin, PlatformPlugin $plugin, string $reason): void
    {
        $this->assertSettingsCapability($admin);

        if ($plugin->is_core) {
            throw ValidationException::withMessages(['plugin' => ['Core platform plugins cannot be uninstalled.']]);
        }

        $publicId = $plugin->public_id;
        $slug = $plugin->slug;
        $plugin->delete();

        $this->auditLogger->record(
            actor: $admin,
            action: 'plugins.uninstalled',
            targetType: 'platform_plugin',
            targetPublicId: $publicId,
            reason: $reason,
            beforeState: ['slug' => $slug],
        );
        $this->runtimeRegistry->forgetCache();
    }

    // ------------------------------------------------------------------
    // Theme Manager
    // ------------------------------------------------------------------

    public function ensureDefaultThemes(): void
    {
        $activeBrand = $this->brandingService->activeConfiguration();

        $defaults = [
            [
                'slug' => 'huipper-teal-classic',
                'name' => 'Huipper Teal Classic',
                'version' => '1.0.0',
                'author' => 'Huipper Design',
                'description' => 'Default WCAG 2.2 AA creator studio theme with balanced deep teal accents.',
                'primary_hex' => '#0F766E',
                'font_family' => 'Inter, system-ui, sans-serif',
                'border_radius' => '12px',
                'layout_density' => 'comfortable',
                'is_system' => true,
            ],
            [
                'slug' => 'indigo-studio',
                'name' => 'Indigo Studio',
                'version' => '1.0.0',
                'author' => 'Huipper Design',
                'description' => 'Crisp royal indigo accent palette tailored for tech, music, and digital art creators.',
                'primary_hex' => '#4338CA',
                'font_family' => 'Plus Jakarta Sans, system-ui, sans-serif',
                'border_radius' => '14px',
                'layout_density' => 'comfortable',
                'is_system' => true,
            ],
            [
                'slug' => 'crimson-editorial',
                'name' => 'Crimson Editorial',
                'version' => '1.0.0',
                'author' => 'Huipper Design',
                'description' => 'High-contrast magazine crimson theme designed for writers, chefs, and lifestyle creators.',
                'primary_hex' => '#BE123C',
                'font_family' => 'DM Sans, system-ui, sans-serif',
                'border_radius' => '10px',
                'layout_density' => 'spacious',
                'is_system' => true,
            ],
            [
                'slug' => 'emerald-minimal',
                'name' => 'Emerald Minimal',
                'version' => '1.0.0',
                'author' => 'Huipper Design',
                'description' => 'Clean compact emerald layout built for fitness, wellness, and coaching communities.',
                'primary_hex' => '#047857',
                'font_family' => 'Inter, system-ui, sans-serif',
                'border_radius' => '8px',
                'layout_density' => 'compact',
                'is_system' => true,
            ],
        ];

        $anyActive = PlatformTheme::query()->where('is_active', true)->exists();

        foreach ($defaults as $idx => $t) {
            $derived = $this->tokenGenerator->derive($t['primary_hex']);
            PlatformTheme::query()->firstOrCreate(
                ['slug' => $t['slug']],
                array_merge($t, [
                    'is_active' => ! $anyActive && (
                        strcasecmp((string) $activeBrand->primary_hex, $t['primary_hex']) === 0 || $idx === 0
                    ),
                    'preview_tokens' => [
                        'light' => $derived['light_tokens'] ?? [],
                        'dark' => $derived['dark_tokens'] ?? [],
                    ],
                ])
            );
            if (! $anyActive && PlatformTheme::query()->where('is_active', true)->exists()) {
                $anyActive = true;
            }
        }
    }

    /**
     * @param  array{name: string, primary_hex: string, font_family?: string, border_radius?: string, layout_density?: string, description?: string}  $input
     */
    public function createTheme(User $admin, array $input, string $reason): PlatformTheme
    {
        $this->assertSettingsCapability($admin);

        $slug = Str::slug(trim($input['name']));
        if ($slug === '' || PlatformTheme::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => ['A theme with this name/slug already exists.']]);
        }

        // Derive & validate WCAG 2.2 AA contrast tokens
        $derived = $this->tokenGenerator->derive((string) $input['primary_hex']);
        $normalizedHex = $this->tokenGenerator->normalizeHex((string) $input['primary_hex']);

        $theme = PlatformTheme::query()->create([
            'slug' => $slug,
            'name' => trim($input['name']),
            'version' => '1.0.0',
            'author' => $admin->display_name,
            'description' => trim((string) ($input['description'] ?? 'Custom admin theme preset')),
            'primary_hex' => $normalizedHex,
            'font_family' => trim((string) ($input['font_family'] ?? 'Inter, system-ui, sans-serif')),
            'border_radius' => trim((string) ($input['border_radius'] ?? '12px')),
            'layout_density' => in_array(($input['layout_density'] ?? 'comfortable'), ['compact', 'comfortable', 'spacious'], true)
                ? ($input['layout_density'] ?? 'comfortable')
                : 'comfortable',
            'is_system' => false,
            'is_active' => false,
            'preview_tokens' => [
                'light' => $derived['light_tokens'] ?? [],
                'dark' => $derived['dark_tokens'] ?? [],
            ],
            'updated_by_user_id' => $admin->id,
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'themes.created',
            targetType: 'platform_theme',
            targetPublicId: $theme->public_id,
            reason: $reason,
            afterState: ['slug' => $theme->slug, 'primary_hex' => $theme->primary_hex],
        );

        return $theme;
    }

    /**
     * Activates a theme and atomically publishes its primary color to BrandConfiguration
     * so Web, Admin, SSR, and Flutter /api/v1/bootstrap update live.
     */
    public function activateTheme(User $admin, PlatformTheme $theme, string $reason): PlatformTheme
    {
        $this->assertSettingsCapability($admin);

        return DB::transaction(function () use ($admin, $theme, $reason): PlatformTheme {
            PlatformTheme::query()->where('is_active', true)->update(['is_active' => false]);
            $theme->update([
                'is_active' => true,
                'updated_by_user_id' => $admin->id,
            ]);

            $activeBrand = $this->brandingService->activeConfiguration();
            $this->brandingService->publish(
                admin: $admin,
                input: [
                    'app_name' => $activeBrand->app_name,
                    'default_page_title' => $activeBrand->default_page_title,
                    'meta_description' => $activeBrand->meta_description,
                    'primary_hex' => $theme->primary_hex,
                    'support_email' => $activeBrand->support_email,
                    'support_url' => $activeBrand->support_url,
                    'footer_text' => $activeBrand->footer_text,
                ],
                expectedActiveVersion: $activeBrand->version,
                changeNote: "Theme Manager activated '{$theme->name}': {$reason}",
            );

            $this->auditLogger->record(
                actor: $admin,
                action: 'themes.activated',
                targetType: 'platform_theme',
                targetPublicId: $theme->public_id,
                reason: $reason,
                afterState: ['slug' => $theme->slug, 'primary_hex' => $theme->primary_hex],
            );

            $this->runtimeRegistry->forgetCache();

            return $theme->fresh() ?? $theme;
        });
    }

    public function deleteTheme(User $admin, PlatformTheme $theme, string $reason): void
    {
        $this->assertSettingsCapability($admin);

        if ($theme->is_system || $theme->is_active) {
            throw ValidationException::withMessages(['theme' => ['Active or built-in system themes cannot be deleted.']]);
        }

        $publicId = $theme->public_id;
        $slug = $theme->slug;
        $theme->delete();

        $this->auditLogger->record(
            actor: $admin,
            action: 'themes.deleted',
            targetType: 'platform_theme',
            targetPublicId: $publicId,
            reason: $reason,
            beforeState: ['slug' => $slug],
        );
    }

    private function assertSettingsCapability(User $admin): void
    {
        if (! $admin->hasStaffCapability('settings')) {
            throw new AuthorizationException('Staff settings capability is required to manage plugins and themes.');
        }
    }
}
