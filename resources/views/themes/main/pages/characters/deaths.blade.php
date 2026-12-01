<article>
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => null,
        'title' => __('Recent deaths'),
        'description' => null,
    ])

    <livewire:public.game-character.character-deaths />
</article>
