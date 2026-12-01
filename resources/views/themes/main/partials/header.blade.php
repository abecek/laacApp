@php($brandName = app(\App\Application\Theme\PublicThemeBranding::class)->name())

<header class="laac-banner-header border-b border-laac-border-soft bg-laac-canvas">
    <x-public.theme-banner theme="main" />

    <div @class([
        'laac-banner-content mx-auto w-full max-w-7xl px-4',
        'py-4 lg:py-10' => $prioritizeMainContent ?? false,
        'py-7 lg:py-10' => !($prioritizeMainContent ?? false),
    ])>
        @if ($prioritizeMainContent ?? false)
            <p class="text-lg font-bold text-laac-heading lg:text-5xl">{{ $brandName }}</p>
        @else
            <h1 class="text-4xl font-bold text-laac-heading sm:text-5xl">{{ $brandName }}</h1>
        @endif
    </div>
</header>
