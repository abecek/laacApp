@php($branding = app(\App\Application\Theme\PublicThemeBranding::class))

<header class="harbor-header laac-banner-header">
    <x-public.theme-banner theme="harbor" />

    <div class="harbor-heading-content laac-banner-content px-3 pt-1.5 pb-3.5 sm:px-5 sm:pt-3 sm:pb-5">
        <div class="harbor-status flex flex-wrap items-center justify-end gap-2">
            @include(public_theme_view('partials.online-status'))
            @include(public_theme_view('partials.locale-switch'))
        </div>

        @if ($branding->showsHeaderTitle())
            @if ($prioritizeMainContent ?? false)
                <div class="harbor-brand-wrapper laac-brand-title">
            @else
                <h1 class="harbor-brand-wrapper laac-brand-title">
            @endif
                <a href="{{ public_route('home') }}" class="harbor-brand inline-block max-w-full">
                    <span>{{ $branding->name() }}</span>
                </a>
            @if ($prioritizeMainContent ?? false)
                </div>
            @else
                </h1>
            @endif
        @elseif (! ($prioritizeMainContent ?? false))
            <h1 class="sr-only">{{ $branding->name() }}</h1>
        @endif
    </div>
</header>
