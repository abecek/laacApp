<article>
    <p class="text-sm font-semibold uppercase tracking-wide text-amber-300">Homepage</p>
    <h2 class="mt-3 text-2xl font-bold text-white">Public portal content area</h2>
    <p class="mt-4 leading-7 text-stone-300">
        This central region is connected to the public content read service while the full publishing workflow remains
        intentionally deferred.
    </p>

    <div class="mt-6 space-y-4">
        <section class="rounded border border-stone-700 p-4">
            <h3 class="font-semibold text-stone-100">Latest news placeholder</h3>

            @forelse ($latestNewsPosts as $newsPost)
                <article class="mt-4 border-t border-stone-800 pt-4 first:border-t-0 first:pt-0">
                    <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                        <h4 class="font-semibold text-stone-100">{{ $newsPost->title }}</h4>

                        @if ($newsPost->publishedAt !== null)
                            <time class="text-xs uppercase tracking-wide text-stone-500" datetime="{{ $newsPost->publishedAt->toDateString() }}">
                                {{ $newsPost->publishedAt->toFormattedDateString() }}
                            </time>
                        @endif
                    </div>

                    @if ($newsPost->category !== null)
                        <p class="mt-1 text-xs uppercase tracking-wide text-amber-300">{{ $newsPost->category->title }}</p>
                    @endif

                    <p class="mt-2 text-sm leading-6 text-stone-400">
                        {{ $newsPost->excerpt ?: 'No excerpt has been prepared for this public post yet.' }}
                    </p>
                </article>
            @empty
                <p class="mt-2 text-sm leading-6 text-stone-400">
                    No published news is available yet. Future news posts will stack vertically across the full central
                    content width.
                </p>
            @endforelse

            @if ($latestNewsPosts->hasPages())
                <div class="mt-4">
                    {{ $latestNewsPosts->links() }}
                </div>
            @endif
        </section>

        <section class="rounded border border-stone-700 p-4">
            <h3 class="font-semibold text-stone-100">Changelog placeholder</h3>
            <p class="mt-2 text-sm leading-6 text-stone-400">
                Reserved for a future changelog teaser or link below the news section.
            </p>
        </section>
    </div>
</article>
