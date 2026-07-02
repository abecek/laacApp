<section id="homepage-news-list" class="scroll-mt-24 rounded border border-stone-700 p-4">
    <h3 class="font-semibold text-stone-100">Latest news placeholder</h3>

    @forelse ($latestNewsPosts as $newsPost)
        <article
            @if ($loop->first && $newsPost->body !== null)
                x-data="{ expanded: @entangle('isNewsExpanded') }"
                x-ref="featuredArticle"
            @endif
            class="mt-4 scroll-mt-24 border-t border-stone-800 pt-4 first:border-t-0 first:pt-0"
        >
            <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                <h4 class="font-semibold text-stone-100">
                    <a class="hover:text-amber-300" href="{{ route('news.show', $newsPost->slug) }}">
                        {{ $newsPost->title }}
                    </a>
                </h4>

                @if ($newsPost->publishedAt !== null)
                    <time class="text-xs uppercase tracking-wide text-stone-500" datetime="{{ $newsPost->publishedAt->toDateString() }}">
                        {{ $newsPost->publishedAt->toFormattedDateString() }}
                    </time>
                @endif
            </div>

            @if ($newsPost->category !== null)
                <p class="mt-1 text-xs uppercase tracking-wide text-amber-300">{{ $newsPost->category->title }}</p>
            @endif

            @if ($loop->first && $newsPost->body !== null)
                @php
                    $isBodyLongerThanLimit = mb_strlen($newsPost->body) > $featuredBodyLimit;
                    $previewBody = $isBodyLongerThanLimit
                        ? mb_substr($newsPost->body, 0, $featuredBodyLimit)
                        : $newsPost->body;
                    $remainingBody = $isBodyLongerThanLimit
                        ? mb_substr($newsPost->body, $featuredBodyLimit)
                        : '';
                @endphp

                <div class="mt-3 space-y-3">
                    <p class="whitespace-pre-line text-sm leading-6 text-stone-300">{{ $previewBody }}</p>

                    @if ($isBodyLongerThanLimit)
                        <div
                            class="grid overflow-hidden transition-[grid-template-rows] duration-300 ease-out"
                            x-bind:class="expanded ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'"
                        >
                            <div class="min-h-0 overflow-hidden">
                                <p class="whitespace-pre-line text-sm leading-6 text-stone-300">{{ $remainingBody }}</p>
                            </div>
                        </div>
                    @endif

                    @if ($isBodyLongerThanLimit)
                        <button
                            type="button"
                            x-bind:aria-expanded="expanded.toString()"
                            x-on:click="
                                if (expanded) {
                                    expanded = false;
                                    $nextTick(() => $refs.featuredArticle.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                                } else {
                                    expanded = true;
                                }
                            "
                            class="text-sm font-semibold text-amber-300 transition hover:text-amber-200"
                        >
                            <span x-text="expanded ? 'Show Less' : 'See More'">{{ $isNewsExpanded ? 'Show Less' : 'See More' }}</span>
                        </button>
                    @endif
                </div>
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
            {{ $latestNewsPosts->links('themes.main.pagination.livewire', ['scrollTo' => '#homepage-news-list']) }}
        </div>
    @endif
</section>
