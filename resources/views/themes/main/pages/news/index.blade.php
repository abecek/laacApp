<article>
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'News',
        'title' => 'Latest News',
        'description' => 'Published news entries from the public content service.',
    ])

    <livewire:public.content.news-index-list />
</article>
