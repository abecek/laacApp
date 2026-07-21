@php
    /** @var array{header: string, stickyTopbar: string, announcement: string, leftSidebar: string, rightSidebar: string, footer: string} $partialViews */
    /** @var string|null $pageView */
@endphp

<!DOCTYPE html>
<html lang="{{ $publicLocalization['active']['html_language'] ?? str_replace('_', '-', app()->getLocale()) }}">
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
    <body class="min-h-screen bg-stone-950 text-stone-100 antialiased">
        <div class="min-h-screen bg-[radial-gradient(circle_at_top,_rgba(120,113,108,0.25),_transparent_34rem)]">
            @include($partialViews['header'])
            @include($partialViews['stickyTopbar'])
            @include($partialViews['announcement'])

            <main class="mx-auto grid w-full max-w-7xl gap-5 px-4 py-6 lg:grid-cols-[17rem_minmax(0,1fr)_18rem]">
                <aside class="order-1 space-y-4 lg:sticky lg:top-20 lg:self-start">
                    @include($partialViews['leftSidebar'])
                </aside>

                <section class="order-3 min-w-0 rounded border border-stone-700/70 bg-stone-900/90 p-5 shadow-xl shadow-black/20 lg:order-2">
                    @isset($pageView)
                        @include($pageView)
                    @endisset
                </section>

                <aside class="order-2 space-y-4 lg:order-3 lg:sticky lg:top-20 lg:self-start">
                    @include($partialViews['rightSidebar'])
                </aside>
            </main>

            @include($partialViews['footer'])
        </div>

        @livewireScripts
    </body>
</html>
