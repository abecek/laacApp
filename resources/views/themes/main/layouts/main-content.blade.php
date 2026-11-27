<section @class([
    'min-w-0 rounded border border-stone-700/70 bg-stone-900/90 shadow-xl shadow-black/20 lg:order-2',
    'order-1 p-3 sm:p-5' => $prioritizeMainContent ?? false,
    'order-3 p-5' => !($prioritizeMainContent ?? false),
])>
    @isset($pageView)
        @php($sectionLabel = $sidebarSectionLabel ?? $pageSectionLabel ?? null)
        @if (filled($sectionLabel))
            <p data-sidebar-section-label class="mb-3 wrap-anywhere text-sm font-semibold uppercase tracking-wide text-amber-300">
                {{ $sectionLabel }}
            </p>
        @endif
        @include($pageView)
    @endisset
</section>
