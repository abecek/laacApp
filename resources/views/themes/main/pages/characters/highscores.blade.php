<article>
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('World'),
        'title' => __('Highscores'),
        'description' => __('Compare the highest-level publicly available characters.'),
    ])

    <livewire:public.game-character.character-highscores />
</article>
