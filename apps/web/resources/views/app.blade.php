@php
    /** @var \App\Domains\Configuration\Services\BrandingService $brandingService */
    $brandingService = app(\App\Domains\Configuration\Services\BrandingService::class);
    /** @var \App\Domains\Operations\Services\PluginRuntimeRegistry $pluginRegistry */
    $pluginRegistry = app(\App\Domains\Operations\Services\PluginRuntimeRegistry::class);
    $activeBrand = $brandingService->activeConfiguration();
    $activeTheme = $pluginRegistry->activeTheme();
    $isNoIndex = request()->is('admin*', 'studio*', 'settings*', 'messages*', 'library*', 'login', 'register', 'forgot-password', 'reset-password*');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-density="{{ $activeTheme['layout_density'] }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if($isNoIndex)
            <meta name="robots" content="noindex, nofollow">
        @endif
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400..600;1,9..40,400..500&family=Instrument+Serif:ital@0;1&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
        <style id="cp-brand-tokens">{!! $brandingService->activeCssVariables() !!}</style>
        <style id="cp-theme-layout">{!! $pluginRegistry->activeThemeCssVariables() !!}</style>
        <title inertia>{{ $activeBrand->default_page_title }}</title>
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="cp-body antialiased">
        @inertia
    </body>
</html>
