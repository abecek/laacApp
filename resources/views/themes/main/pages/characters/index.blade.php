<article>
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('World'),
        'title' => __('Character Search'),
        'description' => __('Find publicly available characters by the beginning of their name.'),
    ])

    <livewire:public.game-character.character-search />
</article>
