<article>
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Changelog',
        'title' => 'Server Changelog',
        'description' => 'Published changelog entries from the public content service.',
    ])

    <livewire:public.content.changelog-index-list />
</article>
