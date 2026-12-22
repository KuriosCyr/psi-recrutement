<!DOCTYPE html>
<html lang="fr" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ $meta['title'] ?? config('app.name') }}</title>
        @isset($meta)
            {{-- Balises SEO rendues côté serveur (portail public) --}}
            <meta name="description" content="{{ $meta['description'] ?? '' }}">
            <link rel="canonical" href="{{ $meta['url'] ?? url()->current() }}">
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="{{ config('app.name') }}">
            <meta property="og:title" content="{{ $meta['title'] ?? config('app.name') }}">
            <meta property="og:description" content="{{ $meta['description'] ?? '' }}">
            <meta property="og:url" content="{{ $meta['url'] ?? url()->current() }}">
            <meta property="og:image" content="{{ asset('images/logo.svg') }}">
            <meta property="og:locale" content="fr_FR">
            @isset($meta['jsonLd'])
                <script type="application/ld+json">{!! json_encode($meta['jsonLd'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
            @endisset
        @else
            <meta name="robots" content="noindex, nofollow">
        @endisset
        <style>
            html { background-color: #fff; }
            html.dark { background-color: oklch(0.145 0 0); }
        </style>
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @vite(['resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
        @isset($noscript)
            <noscript>{!! $noscript !!}</noscript>
        @endisset
    </body>
</html>
