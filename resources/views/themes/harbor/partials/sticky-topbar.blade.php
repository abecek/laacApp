@php
    $topbarLinks = $publicNavigation['topbar']['links'] ?? [];
    $leadingLink = array_shift($topbarLinks);
    $sidebar = $publicNavigation['sidebar'] ?? [];
    $sectionItems = array_map(
        static fn (array $section): array => [
            'label' => $section['label'],
            'url' => null,
            'children' => $section['links'],
        ],
        $sidebar['sections'] ?? [],
    );
    $harborNavigation = [
        ...($leadingLink ? [$leadingLink] : []),
        ...$sectionItems,
        ...($sidebar['links'] ?? []),
        ...$topbarLinks,
        ...($publicNavigation['footer']['links'] ?? []),
    ];
@endphp

<nav aria-label="{{ __('Navigation') }}" class="harbor-topbar sticky top-0 z-30 px-3 sm:px-5">
    <div class="hidden lg:block" data-harbor-desktop-nav>
        @include(public_theme_view('partials.navigation-items'), ['items' => $harborNavigation, 'desktop' => true])
    </div>

    <details id="public-mobile-navigation" class="lg:hidden">
        <summary class="harbor-topbar-item inline-flex min-h-11 cursor-pointer list-none items-center gap-2">
            <x-heroicon-o-bars-3 class="size-5 shrink-0" aria-hidden="true" />
            {{ __('Menu') }}
        </summary>
        <div class="harbor-mobile-menu theme-scrollbar space-y-3">
            @include(public_theme_view('partials.navigation-items'), ['items' => $harborNavigation, 'desktop' => false])
            <div class="harbor-utility space-y-3">
                @include($partialViews['rightSidebar'], ['inMobileMenu' => true, 'showGalleryInSidebar' => false])
            </div>
        </div>
    </details>
</nav>
