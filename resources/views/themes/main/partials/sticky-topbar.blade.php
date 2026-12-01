<nav aria-label="{{ __('Navigation') }}"
    class="relative border-b border-laac-border bg-laac-surface/95 shadow-lg shadow-laac-shadow/20 backdrop-blur">
    <div class="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-2 px-3 py-2
        text-sm lg:gap-3 lg:px-4 lg:py-3">
        @include(public_theme_view('partials.mobile-navigation'))

        <div class="hidden flex-wrap items-center gap-3 font-medium text-laac-strong lg:flex">
            @include(public_theme_view('partials.topbar-links'), ['mobileMenuLinks' => false])
        </div>

        <div class="flex min-w-0 flex-wrap items-center gap-2 lg:gap-3">
            @include(public_theme_view('partials.online-status'))
            @include(public_theme_view('partials.locale-switch'))
        </div>
    </div>
</nav>
