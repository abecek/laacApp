<section @class([
    'min-w-0 rounded border border-stone-700/70 bg-stone-900/90 shadow-xl shadow-black/20 lg:order-2',
    'order-1 p-3 sm:p-5' => $prioritizeMainContent ?? false,
    'order-3 p-5' => !($prioritizeMainContent ?? false),
])>
    @isset($pageView)
        @include($pageView)
    @endisset
</section>
