<section @class([
    'laac-panel laac-panel--elevated lg:order-2' => ! ($bareMainContent ?? false),
    'order-1 p-3 sm:p-5' => ! ($bareMainContent ?? false) && ($prioritizeMainContent ?? false),
    'order-3 p-5' => ! ($bareMainContent ?? false) && ! ($prioritizeMainContent ?? false),
])>
    @isset($pageView)
        @php($sectionLabel = $sidebarSectionLabel ?? $pageSectionLabel ?? null)
        @if (filled($sectionLabel))
            <p data-sidebar-section-label class="mb-3 wrap-anywhere laac-section-label">
                {{ $sectionLabel }}
            </p>
        @endif
        @include($pageView)
    @endisset
</section>
