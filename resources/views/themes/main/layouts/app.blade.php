@php
    /** @var array{header: string, stickyTopbar: string, announcement: string, leftSidebar: string, rightSidebar: string, footer: string} $partialViews */
    /** @var string|null $pageView */
@endphp

<x-public.theme-document :localization="$publicLocalization ?? []">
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
</x-public.theme-document>
