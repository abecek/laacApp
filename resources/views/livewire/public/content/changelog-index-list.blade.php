<div id="changelog-index-list" class="scroll-mt-24">
    <div class="mt-6 space-y-4">
        @forelse ($posts as $post)
            <article class="rounded border border-stone-700 p-4">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                    <h3 class="font-semibold text-stone-100">
                        <a class="hover:text-amber-300" href="{{ route('changelog.show', $post->slug) }}">
                            {{ $post->title }}
                        </a>
                    </h3>

                    @if ($post->publishedAt !== null)
                        <time class="text-xs uppercase tracking-wide text-stone-500" datetime="{{ $post->publishedAt->toDateString() }}">
                            {{ $post->publishedAt->toFormattedDateString() }}
                        </time>
                    @endif
                </div>

                <p class="mt-3 text-sm leading-6 text-stone-400">
                    {{ $post->excerpt ?: 'No excerpt has been prepared for this changelog entry yet.' }}
                </p>
            </article>
        @empty
            <section class="rounded border border-stone-700 p-4">
                <p class="text-sm leading-6 text-stone-400">No published changelog entries are available yet.</p>
            </section>
        @endforelse
    </div>

    @if ($posts->hasPages())
        <div class="mt-6">
            {{ $posts->links('themes.main.pagination.livewire', ['scrollTo' => '#changelog-index-list']) }}
        </div>
    @endif
</div>
