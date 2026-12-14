<?php

namespace App\Domains\Operations\Services;

use App\Domains\Operations\Models\PlatformPlugin;
use App\Domains\Operations\Models\PlatformTheme;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Live runtime registry for Admin Plugin Manager & Theme Manager.
 * Services and HTTP responses query this registry so toggling plugins or activating themes
 * takes immediate effect across Web, API, SSR, and Mobile bootstrap.
 */
final class PluginRuntimeRegistry
{
    private const CACHE_KEY_PLUGINS = 'cp:runtime:plugins:v1';

    private const CACHE_KEY_THEME = 'cp:runtime:active_theme:v1';

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY_PLUGINS);
        Cache::forget(self::CACHE_KEY_THEME);
    }

    /**
     * @return array<string, array{is_enabled: bool, settings: array<string, mixed>}>
     */
    public function allPlugins(): array
    {
        return Cache::remember(self::CACHE_KEY_PLUGINS, 60, function (): array {
            if (! Schema::hasTable('platform_plugins')) {
                return [];
            }

            $map = [];
            foreach (PlatformPlugin::query()->get(['slug', 'is_enabled', 'settings']) as $p) {
                $map[$p->slug] = [
                    'is_enabled' => (bool) $p->is_enabled,
                    'settings' => is_array($p->settings) ? $p->settings : [],
                ];
            }

            return $map;
        });
    }

    /**
     * Checks whether a plugin is enabled at runtime.
     * If the plugin row does not exist yet (e.g. unseeded unit test DB), defaults to $defaultIfUnregistered.
     */
    public function isEnabled(string $slug, bool $defaultIfUnregistered = true): bool
    {
        $all = $this->allPlugins();
        if (! isset($all[$slug])) {
            return $defaultIfUnregistered;
        }

        return (bool) $all[$slug]['is_enabled'];
    }

    /**
     * @return list<string>
     */
    public function enabledSlugs(): array
    {
        $slugs = [];
        foreach ($this->allPlugins() as $slug => $meta) {
            if ($meta['is_enabled']) {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    public function getSetting(string $slug, string $key, mixed $default = null): mixed
    {
        $all = $this->allPlugins();

        return $all[$slug]['settings'][$key] ?? $default;
    }

    /**
     * @return array{slug: string, name: string, font_family: string, border_radius: string, layout_density: string, primary_hex: string}
     */
    public function activeTheme(): array
    {
        return Cache::remember(self::CACHE_KEY_THEME, 60, function (): array {
            $fallback = [
                'slug' => 'huipper-teal-classic',
                'name' => 'Huipper Teal Classic',
                'font_family' => 'Inter, system-ui, sans-serif',
                'border_radius' => '12px',
                'layout_density' => 'comfortable',
                'primary_hex' => '#0F766E',
            ];

            if (! Schema::hasTable('platform_themes')) {
                return $fallback;
            }

            $theme = PlatformTheme::query()->where('is_active', true)->first();
            if ($theme === null) {
                return $fallback;
            }

            return [
                'slug' => $theme->slug,
                'name' => $theme->name,
                'font_family' => $theme->font_family,
                'border_radius' => $theme->border_radius,
                'layout_density' => $theme->layout_density,
                'primary_hex' => $theme->primary_hex,
            ];
        });
    }

    public function activeThemeCssVariables(): string
    {
        $t = $this->activeTheme();
        $font = str_replace([';', '{', '}', '<', '>'], '', $t['font_family']);
        $radius = preg_match('/^\d{1,2}px$/', $t['border_radius']) ? $t['border_radius'] : '12px';
        [$cardPad, $sectionGap] = match ($t['layout_density']) {
            'compact' => ['1rem', '0.875rem'],
            'spacious' => ['1.5rem', '1.5rem'],
            default => ['1.25rem', '1.25rem'],
        };

        return ":root { --cp-font-family: {$font}; --cp-radius: {$radius}; --cp-density-card-pad: {$cardPad}; --cp-density-gap: {$sectionGap}; }";
    }
}
