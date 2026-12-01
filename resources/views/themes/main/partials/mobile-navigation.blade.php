<details id="public-mobile-navigation" class="group/menu shrink-0 lg:hidden">
    <summary class="flex min-h-11 list-none items-center gap-2 rounded border border-laac-border-strong px-3
        font-semibold text-laac-text group-open/menu:border-laac-accent-border/60 group-open/menu:text-laac-accent-text
        focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-laac-accent
        [&::-webkit-details-marker]:hidden">
        <svg class="size-5 shrink-0 group-open/menu:hidden" aria-hidden="true" viewBox="0 0 24 24"
            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <path d="M4 6h16M4 12h16M4 18h16" />
        </svg>
        <svg class="hidden size-5 shrink-0 group-open/menu:block" aria-hidden="true" viewBox="0 0 24 24"
            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <path d="m6 6 12 12M18 6 6 18" />
        </svg>
        {{ __('Menu') }}
    </summary>

    <div class="theme-scrollbar absolute inset-x-0 top-full max-h-[calc(100dvh-7rem)] overflow-y-auto
        overscroll-contain border-b border-laac-border bg-laac-canvas p-3 pb-16 shadow-xl shadow-laac-shadow/50">
        <div class="mx-auto max-w-2xl space-y-2">
            @if ($publicNavigation['topbar']['links'] ?? [])
                <div data-mobile-topbar-links class="rounded border border-laac-border-soft p-1 font-medium text-laac-text">
                    @include(public_theme_view('partials.topbar-links'), ['mobileMenuLinks' => true])
                </div>
            @endif
            @if (($publicNavigation['sidebar']['links'] ?? []) || ($publicNavigation['sidebar']['sections'] ?? []))
                <details class="rounded border border-laac-border-soft">
                    <summary class="min-h-11 px-3 py-2.5 font-semibold text-laac-strong">{{ __('Navigation') }}</summary>
                    <div class="px-2 pb-2">
                        @include($partialViews['leftSidebar'], ['inMobileMenu' => true])
                    </div>
                </details>
            @endif
            <details class="rounded border border-laac-border-soft">
                <summary class="min-h-11 px-3 py-2.5 font-semibold text-laac-strong">
                    {{ __('Account and server') }}
                </summary>
                <div class="space-y-2 px-2 pb-2">
                    @include($partialViews['rightSidebar'], ['inMobileMenu' => true])
                </div>
            </details>
        </div>
    </div>
</details>
