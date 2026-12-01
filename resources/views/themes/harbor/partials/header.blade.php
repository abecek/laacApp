@php($brandName = app(\App\Application\Theme\PublicThemeBranding::class)->name())

<header class="harbor-header laac-banner-header">
    <x-public.theme-banner theme="harbor" />

    <div class="harbor-heading-content laac-banner-content px-3 pt-1.5 pb-3.5 sm:px-5 sm:pt-3 sm:pb-5">
        <div class="harbor-status flex flex-wrap items-center justify-end gap-2">
            @include(public_theme_view('partials.online-status'))
            @include(public_theme_view('partials.locale-switch'))
        </div>

        @if ($prioritizeMainContent ?? false)
            <div class="harbor-brand-wrapper">
        @else
            <h1 class="harbor-brand-wrapper">
        @endif
            <a href="{{ public_route('home') }}" class="harbor-brand inline-flex min-w-0 max-w-full items-center gap-3">
                <x-heroicon-o-shield-check class="harbor-brand-mark size-8 shrink-0 sm:size-10" aria-hidden="true" />
                <span class="wrap-anywhere">{{ $brandName }}</span>
            </a>
        @if ($prioritizeMainContent ?? false)
            </div>
        @else
            </h1>
        @endif
    </div>
</header>
