<div id="character-deaths" class="mt-6 space-y-6 scroll-mt-24">
    @include(public_theme_view('partials.characters.death-history'), [
        'history' => $deaths,
        'showVictim' => true,
    ])

    @if ($deaths?->hasPages())
        {{ $deaths->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#character-deaths']) }}
    @endif

    @include(public_theme_view('partials.content.list-loading'))
</div>
