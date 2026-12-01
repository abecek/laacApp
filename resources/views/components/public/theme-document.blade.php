@props(['localization' => []])

@php($backgroundImage = app(\App\Application\Theme\PublicThemeBranding::class)->backgroundImage())

<!DOCTYPE html>
<html lang="{{ $localization['active']['html_language'] ?? str_replace('_', '-', app()->getLocale()) }}"
    data-public-theme="{{ app(\App\Application\Theme\ResolveThemeView::class)->activeTheme() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if ($localization['robots'] ?? null)
            <meta name="robots" content="{{ $localization['robots'] }}">
        @endif

        <title>{{ $localization['seo_title'] ?? config('app.name', 'LAAC Account Maker') }}</title>
        @if ($localization['meta_description'] ?? null)
            <meta name="description" content="{{ $localization['meta_description'] }}">
        @endif
        <link rel="icon" href="{{ asset('favicon.svg') }}?v=20260703" type="image/svg+xml">

        @if ($localization['canonical'] ?? null)
            <link rel="canonical" href="{{ $localization['canonical'] }}">
            @foreach ($localization['alternates'] as $alternate)
                <link rel="alternate" hreflang="{{ $alternate['hreflang'] }}" href="{{ $alternate['url'] }}">
            @endforeach
        @endif

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body
        class="laac-page min-h-screen antialiased"
        @if ($backgroundImage !== null)
            style="--laac-page-background-image: {{ $backgroundImage }}"
        @endif
    >
        {{ $slot }}
        @livewireScripts
    </body>
</html>
