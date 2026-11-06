<article>
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => null,
        'title' => __('Players online'),
        'description' => null,
    ])

    <livewire:public.game-character.character-online />
</article>
