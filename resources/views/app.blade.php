<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app(\App\Services\LocaleService::class)->directionFor(app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#0ea5e9">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <link rel="icon" type="image/svg+xml" href="/logo.svg">
        @php($seo = \App\Models\PlatformSetting::seoSettings())
        <meta name="description" content="{{ $seo['default_meta_description'] }}">
        <meta name="robots" content="{{ $seo['robots_index'] ? 'index,follow' : 'noindex,nofollow' }}">
        <meta property="og:site_name" content="{{ $seo['og_site_name'] }}">
        <meta property="og:type" content="website">
        <link rel="canonical" href="{{ url()->current() }}">

        <title inertia>{{ $seo['default_meta_title'] ?: config('app.name', 'Mitlance') }}</title>

        {{-- Apply the stored theme before paint to avoid a light/dark flash. --}}
        <script>
            (function () {
                try {
                    var a = localStorage.getItem('appearance') || 'system';
                    var dark = a === 'dark' || (a === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    document.documentElement.classList.toggle('dark', dark);
                } catch (e) {}
            })();
        </script>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|plus-jakarta-sans:600,700,800&display=swap" rel="stylesheet" />

        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
