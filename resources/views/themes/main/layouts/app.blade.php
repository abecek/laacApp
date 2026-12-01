@php
    /** @var array{header: string, stickyTopbar: string, announcement: string, leftSidebar: string, rightSidebar: string, footer: string} $partialViews */
    /** @var string|null $pageView */
@endphp

<!DOCTYPE html>
<html lang="{{ $publicLocalization['active']['html_language'] ?? str_replace('_', '-', app()->getLocale()) }}"
    data-public-theme="{{ app(\App\Application\Theme\ResolveThemeView::class)->activeTheme() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if ($publicLocalization['robots'] ?? null)
            <meta name="robots" content="{{ $publicLocalization['robots'] }}">
        @endif

        <title>{{ $publicLocalization['seo_title'] ?? config('app.name', 'LAAC Account Maker') }}</title>
        @if ($publicLocalization['meta_description'] ?? null)
            <meta name="description" content="{{ $publicLocalization['meta_description'] }}">
        @endif
        <link rel="icon" href="{{ asset('favicon.svg') }}?v=20260703" type="image/svg+xml">

        @if ($publicLocalization['canonical'] ?? null)
            <link rel="canonical" href="{{ $publicLocalization['canonical'] }}">
            @foreach ($publicLocalization['alternates'] as $alternate)
                <link rel="alternate" hreflang="{{ $alternate['hreflang'] }}" href="{{ $alternate['url'] }}">
            @endforeach
        @endif

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="laac-page min-h-screen antialiased">
        <div id="public-page-top" tabindex="-1"
            class="laac-page-glow flex min-h-screen flex-col pb-16 outline-none lg:pb-0">
            <div class="-order-2 sticky top-0 z-30 lg:-order-1">
                @include($partialViews['stickyTopbar'])
            </div>
            <div class="-order-1 lg:-order-2">
                @include($partialViews['header'])
            </div>
            @include($partialViews['announcement'])

            <main class="mx-auto grid w-full max-w-7xl grid-cols-1 gap-5 px-4 py-6
                lg:grid-cols-[15.3425rem_minmax(0,1fr)_16.245rem]">
                @if ($prioritizeMainContent ?? false)
                    @include(public_theme_view('layouts.main-content'))
                @endif

                <aside class="hidden min-w-0 space-y-4 lg:order-1 lg:block lg:sticky lg:top-20 lg:self-start">
                    @include($partialViews['leftSidebar'])
                </aside>

                @unless ($prioritizeMainContent ?? false)
                    @include(public_theme_view('layouts.main-content'))
                @endunless

                @if (config('gallery.enabled') && config('gallery.sidebar_enabled'))
                    <aside class="order-last min-w-0 lg:hidden">
                        @include(public_theme_view('partials.gallery-sidebar'))
                    </aside>
                @endif

                <aside class="hidden min-w-0 space-y-4 lg:order-3 lg:block lg:sticky lg:top-20 lg:self-start">
                    @include($partialViews['rightSidebar'])
                </aside>
            </main>

            @include($partialViews['footer'])
        </div>

        @include(public_theme_view('partials.back-to-top'))
        @livewireScripts
    </body>
</html>
