<div id="character-deaths" class="mt-6 space-y-6 scroll-mt-24">
    @include('themes.main.partials.characters.death-history', [
        'history' => $deaths,
        'showVictim' => true,
    ])

    @if ($deaths?->hasPages())
        {{ $deaths->links('themes.main.pagination.livewire', ['scrollTo' => '#character-deaths']) }}
    @endif

    @include('themes.main.partials.content.list-loading')
</div>
