<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    dir="{{ \App\Support\SupportedLocale::direction(app()->getLocale()) }}"
    class="theme-{{ auth()->check() ? auth()->user()->theme : 'dark' }}"
>
    <head>
        @php
            $seo = \App\Support\SeoMeta::fromInertiaPage($page ?? [], request());
            $manifestUrl = \App\Support\LocalizedPublicUrl::forLocale(
                route('site.webmanifest', ['v' => 10]),
                app()->getLocale(),
            );
        @endphp
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#07101D">
        <meta name="application-name" content="Airmius">
        <meta name="apple-mobile-web-app-title" content="Airmius">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <link rel="manifest" href="{{ $manifestUrl }}">
        <link rel="shortcut icon" href="{{ asset('img/logo/Airmius-PWA-192.png') }}?v=10" type="image/png">
        <link rel="icon" href="{{ asset('img/logo/Airmius-PWA-192.png') }}?v=10" type="image/png" sizes="192x192">
        <link rel="icon" href="{{ asset('img/logo/Airmius-PWA-512.png') }}?v=10" type="image/png" sizes="512x512">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('img/logo/Airmius-PWA-180.png') }}?v=10">
        <title inertia>{{ $seo['title'] }}</title>
        <meta name="description" content="{{ $seo['description'] }}" inertia="description">
        <meta name="robots" content="{{ $seo['robots'] }}" inertia="robots">
        @if ($seo['canonical'])
            <link rel="canonical" href="{{ $seo['canonical'] }}" inertia="canonical">
        @endif
        @foreach ($seo['alternates'] as $alternate)
            <link rel="alternate" hreflang="{{ $alternate['hreflang'] }}" href="{{ $alternate['href'] }}" inertia="alternate:{{ $alternate['hreflang'] }}">
        @endforeach
        @if ($seo['feed'])
            <link rel="alternate" type="application/rss+xml" href="{{ $seo['feed'] }}" title="{{ __('guest_seo.pages.blog.title') }}" inertia="alternate:rss">
        @endif
        <meta property="og:site_name" content="{{ $seo['site_name'] }}" inertia="og:site_name">
        <meta property="og:type" content="{{ $seo['type'] }}" inertia="og:type">
        <meta property="og:title" content="{{ $seo['title'] }}" inertia="og:title">
        <meta property="og:description" content="{{ $seo['description'] }}" inertia="og:description">
        @if ($seo['canonical'])
            <meta property="og:url" content="{{ $seo['canonical'] }}" inertia="og:url">
        @endif
        <meta property="og:image" content="{{ $seo['image'] }}" inertia="og:image">
        @if (! empty($seo['image_type']))
            <meta property="og:image:type" content="{{ $seo['image_type'] }}" inertia="og:image:type">
        @endif
        @if (! empty($seo['image_width']))
            <meta property="og:image:width" content="{{ $seo['image_width'] }}" inertia="og:image:width">
        @endif
        @if (! empty($seo['image_height']))
            <meta property="og:image:height" content="{{ $seo['image_height'] }}" inertia="og:image:height">
        @endif
        @if (! empty($seo['image_alt']))
            <meta property="og:image:alt" content="{{ $seo['image_alt'] }}" inertia="og:image:alt">
        @endif
        <meta property="og:locale" content="{{ $seo['locale'] }}" inertia="og:locale">
        @foreach ($seo['alternate_locales'] as $alternateLocale)
            <meta property="og:locale:alternate" content="{{ $alternateLocale }}" inertia="og:locale:alternate:{{ $alternateLocale }}">
        @endforeach
        <meta name="twitter:card" content="summary_large_image" inertia="twitter:card">
        <meta name="twitter:title" content="{{ $seo['title'] }}" inertia="twitter:title">
        <meta name="twitter:description" content="{{ $seo['description'] }}" inertia="twitter:description">
        <meta name="twitter:image" content="{{ $seo['image'] }}" inertia="twitter:image">
        @if ($seo['schema_json'])
            <script type="application/ld+json" data-seo-schema="airmius-jsonld-schema">{!! $seo['schema_json'] !!}</script>
        @endif

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
        @env('testing')
            @isset($plainTextAssertions)
                <template data-testid="plain-text-assertions">{{ $plainTextAssertions }}</template>
            @endisset
        @endenv
    </body>
</html>
