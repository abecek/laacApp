@php($branding = app(\App\Application\Theme\PublicThemeBranding::class))
@php($showHeaderTitle = $branding->showsHeaderTitle())

<header class="laac-banner-header border-b border-laac-border-soft bg-laac-canvas">
    <x-public.theme-banner theme="main" />

    <div @class([
        'laac-banner-content mx-auto w-full max-w-7xl px-4',
        'py-4 lg:py-10' => $showHeaderTitle && ($prioritizeMainContent ?? false),
        'py-7 lg:py-10' => $showHeaderTitle && ! ($prioritizeMainContent ?? false),
    ])>
        @if ($showHeaderTitle)
            @if ($prioritizeMainContent ?? false)
                <p class="laac-brand-title text-lg text-laac-heading lg:text-5xl">{{ $branding->name() }}</p>
            @else
                <h1 class="laac-brand-title text-4xl text-laac-heading sm:text-5xl">{{ $branding->name() }}</h1>
            @endif
        @elseif (! ($prioritizeMainContent ?? false))
            <h1 class="sr-only">{{ $branding->name() }}</h1>
        @endif
    </div>
</header>
