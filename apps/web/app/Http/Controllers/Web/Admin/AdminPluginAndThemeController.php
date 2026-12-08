<?php

namespace App\Http\Controllers\Web\Admin;

use App\Domains\Configuration\Services\BrandingService;
use App\Domains\Operations\Models\PlatformPlugin;
use App\Domains\Operations\Models\PlatformTheme;
use App\Domains\Operations\Services\PluginAndThemeManagerService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminPluginAndThemeController extends Controller
{
    public function __construct(
        private readonly PluginAndThemeManagerService $manager,
        private readonly BrandingService $brandingService,
    ) {}

    public function plugins(): Response
    {
        $this->manager->ensureDefaultPlugins();

        $plugins = PlatformPlugin::query()
            ->orderByDesc('is_core')
            ->orderBy('name')
            ->get()
            ->map(fn (PlatformPlugin $p): array => [
                'public_id' => $p->public_id,
                'slug' => $p->slug,
                'name' => $p->name,
                'version' => $p->version,
                'author' => $p->author,
                'category' => $p->category,
                'description' => $p->description,
                'is_core' => $p->is_core,
                'is_enabled' => $p->is_enabled,
                'capabilities' => $p->capabilities ?? [],
                'settings' => $p->settings ?? [],
            ]);

        return Inertia::render('Admin/Plugins', [
            'plugins' => $plugins,
        ]);
    }

    public function installPlugin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'slug' => ['nullable', 'string', 'max:96'],
            'version' => ['nullable', 'string', 'max:32'],
            'author' => ['nullable', 'string', 'max:120'],
            'category' => ['required', 'string', 'in:payments,media,seo,analytics,community,security,extensions'],
            'description' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $this->manager->installPlugin($request->user(), $data, $data['reason']);

        return back()->with('success', 'Plugin installed successfully.');
    }

    public function togglePlugin(Request $request, PlatformPlugin $plugin): RedirectResponse
    {
        $data = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $this->manager->togglePlugin($request->user(), $plugin, (bool) $data['is_enabled'], $data['reason']);

        return back()->with('success', $data['is_enabled'] ? 'Plugin enabled.' : 'Plugin disabled.');
    }

    public function updatePluginSettings(Request $request, PlatformPlugin $plugin): RedirectResponse
    {
        $data = $request->validate([
            'settings_json' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $decoded = json_decode($data['settings_json'], true);
        if (! is_array($decoded)) {
            return back()->with('error', 'Plugin settings must be valid JSON object.');
        }

        $this->manager->updatePluginSettings($request->user(), $plugin, $decoded, $data['reason']);

        return back()->with('success', 'Plugin configuration saved.');
    }

    public function uninstallPlugin(Request $request, PlatformPlugin $plugin): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $this->manager->uninstallPlugin($request->user(), $plugin, $data['reason']);

        return back()->with('success', 'Plugin uninstalled.');
    }

    public function themes(): Response
    {
        $this->manager->ensureDefaultThemes();
        $activeBrand = $this->brandingService->activeConfiguration();

        $themes = PlatformTheme::query()
            ->orderByDesc('is_active')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->map(fn (PlatformTheme $t): array => [
                'public_id' => $t->public_id,
                'slug' => $t->slug,
                'name' => $t->name,
                'version' => $t->version,
                'author' => $t->author,
                'description' => $t->description,
                'primary_hex' => $t->primary_hex,
                'font_family' => $t->font_family,
                'border_radius' => $t->border_radius,
                'layout_density' => $t->layout_density,
                'is_system' => $t->is_system,
                'is_active' => $t->is_active,
            ]);

        return Inertia::render('Admin/Themes', [
            'themes' => $themes,
            'defaultPrimaryHex' => $activeBrand->primary_hex,
            'activeBrandVersion' => $activeBrand->version,
        ]);
    }

    public function createTheme(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'primary_hex' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'font_family' => ['nullable', 'string', 'max:96'],
            'border_radius' => ['nullable', 'string', 'max:16'],
            'layout_density' => ['required', 'string', 'in:compact,comfortable,spacious'],
            'description' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $this->manager->createTheme($request->user(), $data, $data['reason']);

        return back()->with('success', 'Custom theme created.');
    }

    public function activateTheme(Request $request, PlatformTheme $theme): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $this->manager->activateTheme($request->user(), $theme, $data['reason']);

        return back()->with('success', "Theme '{$theme->name}' activated and published live across Web & Mobile.");
    }

    public function deleteTheme(Request $request, PlatformTheme $theme): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $this->manager->deleteTheme($request->user(), $theme, $data['reason']);

        return back()->with('success', 'Custom theme deleted.');
    }
}
