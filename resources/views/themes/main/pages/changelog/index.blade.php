<article>
    @include(public_theme_view('partials.content.section-header'), [
        'title' => __('Changelog'),
    ])

    <livewire:public.content.changelog-index-list />
</article>
