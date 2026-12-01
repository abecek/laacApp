<article>
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('World'),
        'title' => __('Highscores'),
        'description' => __('Compare publicly available characters by level and skills.'),
    ])

    <livewire:public.game-character.character-highscores />
</article>
