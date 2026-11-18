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
        @php
            $seo = \App\Models\PlatformSetting::seoSettings();
            $analytics = \App\Models\PlatformSetting::analyticsSettings();
            $viewer = auth()->user();
            $shouldRenderAnalytics = $analytics['enabled']
                && ($analytics['measurement_id'] !== null || $analytics['gtm_container_id'] !== null)
                && (! $analytics['exclude_staff_traffic'] || ! ($viewer && $viewer->is_staff));
            $globalSchema = [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'Organization',
                        '@id' => url('/').'#organization',
                        'name' => $seo['og_site_name'] ?: 'Mitlance',
                        'url' => url('/'),
                        'logo' => [
                            '@type' => 'ImageObject',
                            'url' => url('/logo.svg'),
                        ],
                    ],
                    [
                        '@type' => 'WebSite',
                        '@id' => url('/').'#website',
                        'url' => url('/'),
                        'name' => $seo['og_site_name'] ?: 'Mitlance',
                        'description' => $seo['default_meta_description'],
                        'publisher' => ['@id' => url('/').'#organization'],
                        'potentialAction' => [
                            '@type' => 'SearchAction',
                            'target' => [
                                '@type' => 'EntryPoint',
                                'urlTemplate' => url('/gigs').'?q={search_term_string}',
                            ],
                            'query-input' => 'required name=search_term_string',
                        ],
                    ],
                ],
            ];
        @endphp
        <meta name="description" content="{{ $seo['default_meta_description'] }}">
        @if(!empty($seo['default_meta_keywords']))
            <meta name="keywords" content="{{ $seo['default_meta_keywords'] }}">
        @endif
        <meta name="robots" content="{{ $seo['robots_index'] ? 'index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1' : 'noindex,nofollow' }}">
        <meta name="googlebot" content="{{ $seo['robots_index'] ? 'index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1' : 'noindex,nofollow' }}">
        @if(!empty($seo['google_site_verification']))
            <meta name="google-site-verification" content="{{ $seo['google_site_verification'] }}">
        @endif
        @if(!empty($seo['bing_site_verification']))
            <meta name="msvalidate.01" content="{{ $seo['bing_site_verification'] }}">
        @endif
        @if(!empty($seo['yandex_site_verification']))
            <meta name="yandex-verification" content="{{ $seo['yandex_site_verification'] }}">
        @endif
        <meta property="og:site_name" content="{{ $seo['og_site_name'] }}">
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $seo['default_meta_title'] }}">
        <meta property="og:description" content="{{ $seo['default_meta_description'] }}">
        <meta property="og:url" content="{{ url()->current() }}">
        @if(!empty($seo['og_default_image']))
            <meta property="og:image" content="{{ str_starts_with($seo['og_default_image'], 'http') ? $seo['og_default_image'] : url($seo['og_default_image']) }}">
        @endif
        <meta name="twitter:card" content="summary_large_image">
        @if(!empty($seo['twitter_handle']))
            <meta name="twitter:site" content="{{ $seo['twitter_handle'] }}">
        @endif
        <meta name="twitter:title" content="{{ $seo['default_meta_title'] }}">
        <meta name="twitter:description" content="{{ $seo['default_meta_description'] }}">
        <link rel="canonical" href="{{ url()->current() }}">
        <link rel="sitemap" type="application/xml" title="Sitemap" href="{{ url('/sitemap.xml') }}">

        @if(!empty($seo['enable_structured_data']))
            <script type="application/ld+json">{!! json_encode($globalSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @endif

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

        @if($shouldRenderAnalytics)
            <script>
                window.dataLayer = window.dataLayer || [];
                function gtag(){dataLayer.push(arguments);}
                (function () {
                    var requireConsent = @json($analytics['require_cookie_consent']);
                    var granted = !requireConsent;
                    if (requireConsent) {
                        try {
                            var stored = JSON.parse(window.localStorage.getItem('hirely_cookie_consent_v1') || 'null');
                            if (stored && stored.mode === 'all') {
                                granted = true;
                            }
                        } catch (e) {}
                    }
                    gtag('consent', 'default', {
                        'analytics_storage': granted ? 'granted' : 'denied',
                        'ad_storage': 'denied',
                        'ad_user_data': 'denied',
                        'ad_personalization': 'denied'
                    });
                })();
            </script>
            @if($analytics['measurement_id'])
                <script async src="https://www.googletagmanager.com/gtag/js?id={{ $analytics['measurement_id'] }}"></script>
                <script>
                    gtag('js', new Date());
                    gtag('config', @json($analytics['measurement_id']), {
                        'anonymize_ip': @json($analytics['anonymize_ip']),
                        'debug_mode': @json($analytics['debug_mode']),
                        'send_page_view': true
                    });
                </script>
            @endif
            @if($analytics['gtm_container_id'])
                <script>
                    (function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
                    new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
                    j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
                    'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
                    })(window,document,'script','dataLayer',@json($analytics['gtm_container_id']));
                </script>
            @endif
        @endif

        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @if($shouldRenderAnalytics && $analytics['gtm_container_id'])
            <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $analytics['gtm_container_id'] }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
        @endif
        @inertia
    </body>
</html>
