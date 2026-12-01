<article>
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => null,
        'title' => __('Players online'),
        'description' => null,
    ])

    <livewire:public.game-character.character-online />
</article>
