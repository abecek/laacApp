@php
    /** @var int $featuredBodyLimit */
    /** @var bool $isNewsExpanded */
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Application\Content\Data\PublicPostData> $latestNewsPosts */

    $isFirstHomepagePage = $latestNewsPosts->currentPage() === 1;
@endphp

<section id="homepage-news-list" class="relative scroll-mt-24 rounded border border-stone-700 p-4">
    <h3 class="font-semibold text-stone-100">Latest News</h3>

    @forelse ($latestNewsPosts as $newsPost)
        <article
            @if ($isFirstHomepagePage && $loop->first && $newsPost->body !== null)
                x-data="{ expanded: @entangle('isNewsExpanded') }"
                x-ref="featuredArticle"
            @endif
            class="mt-4 scroll-mt-24 border-t border-stone-800 pt-4 first:border-t-0 first:pt-0"
        >
            <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                <h4 class="font-semibold text-stone-100">
                    <a class="transition hover:text-amber-300" href="{{ public_route('news.show', $newsPost->slug) }}">
                        {{ $newsPost->title }}
                    </a>
                </h4>

                @include('themes.main.partials.content.meta', ['post' => $newsPost, 'attributes' => new Illuminate\View\ComponentAttributeBag(['class' => 'sm:justify-end'])])
            </div>

            @if ($isFirstHomepagePage && $loop->first && $newsPost->body !== null)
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
        <div class="mt-4">
            @include('themes.main.partials.content.empty-state', [
                'message' => 'No published news is available yet. Future news posts will stack vertically across the full central content width.',
            ])
        </div>
    @endforelse

    @if ($latestNewsPosts->hasPages())
        <div class="mt-4">
            {{ $latestNewsPosts->links('themes.main.pagination.livewire', ['scrollTo' => '#homepage-news-list']) }}
        </div>
    @endif

    @include('themes.main.partials.content.list-loading')
</section>
