<?php

namespace App\Http\Middleware;

use App\Domains\Configuration\Services\BrandingService;
use App\Domains\Operations\Services\PluginRuntimeRegistry;
use App\Support\Api\ApiResponse;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        /** @var BrandingService $branding */
        $branding = app(BrandingService::class);

        return parent::version($request).':brand-v'.$branding->activeConfiguration()->version;
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var BrandingService $brandingService */
        $brandingService = app(BrandingService::class);
        /** @var PluginRuntimeRegistry $pluginRegistry */
        $pluginRegistry = app(PluginRuntimeRegistry::class);
        $brand = $brandingService->activeConfiguration();
        $user = $request->user();

        return [
            ...parent::share($request),
            'requestId' => ApiResponse::requestId($request),
            'branding' => $brand->toPublicBrandingArray(),
            'activeTheme' => $pluginRegistry->activeTheme(),
            'enabledPlugins' => $pluginRegistry->enabledSlugs(),
            'auth' => [
                'user' => ($user !== null && $user->isOperational()) ? $user->toSessionPayload() : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'handoff' => fn () => $request->session()->get('handoff'),
                'mfaSetup' => fn () => $request->session()->get('mfaSetup'),
            ],
            'seo' => [
                'noindex' => $request->is('admin*', 'studio*', 'settings*', 'messages*', 'library*', 'login', 'register', 'forgot-password', 'reset-password*'),
                'canonicalUrl' => $request->url(),
            ],
            'realtime' => [
                'key' => (string) config('reverb.apps.apps.0.key', env('REVERB_APP_KEY', '')),
                'host' => (string) config('reverb.apps.apps.0.options.host', env('REVERB_HOST', '127.0.0.1')),
                'port' => (int) config('reverb.apps.apps.0.options.port', env('REVERB_PORT', 8080)),
                'scheme' => (string) config('reverb.apps.apps.0.options.scheme', env('REVERB_SCHEME', 'http')),
            ],
        ];
    }
}
