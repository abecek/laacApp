<article>
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Homepage',
        'title' => 'Public portal content area',
        'description' => 'This central region is connected to the public content read service while the full publishing workflow remains intentionally deferred.',
    ])

    <div class="mt-6 space-y-4">
        <livewire:public.content.homepage-news-list />

        <section class="rounded border border-laac-border p-4">
            <h3 class="font-semibold text-laac-text">Changelog placeholder</h3>
            <p class="mt-2 text-sm leading-6 text-laac-muted">
                Reserved for a future changelog teaser or link below the news section.
            </p>
        </section>
    </div>
</article>
