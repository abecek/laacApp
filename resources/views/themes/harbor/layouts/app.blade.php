@php($isHomepage = public_request_is(request(), 'home'))

<x-public.theme-document :localization="$publicLocalization ?? []">
    <div id="public-page-top" tabindex="-1" class="harbor-frame flex min-h-screen flex-col pb-16 outline-none">
        @include($partialViews['header'])
        @include($partialViews['stickyTopbar'])
        @include($partialViews['announcement'])

        <main class="harbor-content mt-4">
            <div class="min-w-0 space-y-4">
                @include(public_theme_view('layouts.main-content'), [
                    'bareMainContent' => $isHomepage,
                ])

                @if ($isHomepage && config('gallery.enabled') && config('gallery.sidebar_enabled'))
                    @include(public_theme_view('partials.gallery-sidebar'))
                @endif
            </div>

            <aside class="harbor-utility hidden min-w-0 space-y-4 lg:block" aria-label="{{ __('Account and server') }}">
                @include($partialViews['rightSidebar'], ['showGalleryInSidebar' => false])
            </aside>
        </main>

        <div class="mt-4">
            @include($partialViews['footer'], [
                'showFooterNavigation' => false,
                'footerClass' => 'harbor-footer',
            ])
        </div>
    </div>

    @include(public_theme_view('partials.back-to-top'))
</x-public.theme-document>
