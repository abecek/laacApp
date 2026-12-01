<article>
    @include(public_theme_view('partials.content.section-header'), [
        'title' => __('News'),
    ])

    <livewire:public.content.news-index-list />
</article>
