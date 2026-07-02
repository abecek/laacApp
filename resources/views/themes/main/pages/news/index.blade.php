<article>
    <p class="text-sm font-semibold uppercase tracking-wide text-amber-300">News</p>
    <h2 class="mt-3 text-2xl font-bold text-white">Latest News</h2>
    <p class="mt-4 leading-7 text-stone-300">
        Published news entries from the public content service.
    </p>

    <div class="mt-6 space-y-4">
        @forelse ($posts as $post)
            <article class="rounded border border-stone-700 p-4">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                    <h3 class="font-semibold text-stone-100">
                        <a class="hover:text-amber-300" href="{{ route('news.show', $post->slug) }}">
                            {{ $post->title }}
                        </a>
                    </h3>

                    @if ($post->publishedAt !== null)
                        <time class="text-xs uppercase tracking-wide text-stone-500" datetime="{{ $post->publishedAt->toDateString() }}">
                            {{ $post->publishedAt->toFormattedDateString() }}
                        </time>
                    @endif
                </div>

                @if ($post->category !== null)
                    <p class="mt-1 text-xs uppercase tracking-wide text-amber-300">{{ $post->category->title }}</p>
                @endif

                <p class="mt-3 text-sm leading-6 text-stone-400">
                    {{ $post->excerpt ?: 'No excerpt has been prepared for this news post yet.' }}
                </p>
            </article>
        @empty
            <section class="rounded border border-stone-700 p-4">
                <p class="text-sm leading-6 text-stone-400">No published news is available yet.</p>
            </section>
        @endforelse
    </div>

    @if ($posts->hasPages())
        <div class="mt-6">
            {{ $posts->links() }}
        </div>
    @endif
</article>
