@php
    /** @var bool $isNewsExpanded */
    /** @var \App\Application\Content\Data\ContentBodyPreviewData|null $featuredNewsPreview */
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Application\Content\Data\PublicPostData> $latestNewsPosts */

    $isFirstHomepagePage = $latestNewsPosts->currentPage() === 1;
@endphp

<section id="homepage-news-list" class="relative scroll-mt-24 rounded border border-laac-border p-4">
    <h3 class="font-semibold text-laac-text">Latest News</h3>

    @forelse ($latestNewsPosts as $newsPost)
        <article
            @if ($isFirstHomepagePage && $loop->first && $featuredNewsPreview?->isTruncated)
                x-data
                x-ref="featuredArticle"
            @endif
            class="mt-4 scroll-mt-24 border-t border-laac-border-soft pt-4 first:border-t-0 first:pt-0"
        >
            <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                <h4 class="font-semibold text-laac-text">
                    <a class="transition hover:text-laac-accent" href="{{ public_route('news.show', $newsPost->slug) }}">
                        {{ $newsPost->title }}
                    </a>
                </h4>

                @include(public_theme_view('partials.content.meta'), ['post' => $newsPost, 'attributes' => new Illuminate\View\ComponentAttributeBag(['class' => 'sm:justify-end'])])
            </div>

            @if ($isFirstHomepagePage && $loop->first && $newsPost->body !== null)
                <div class="mt-3 space-y-3">
                    @if ($isNewsExpanded)
                        @include(public_theme_view('partials.content.body'), [
                            'body' => $newsPost->body,
                            'bodyFormat' => $newsPost->localization->bodyFormat,
                            'emptyMessage' => 'No body has been prepared for this public post yet.',
                            'id' => "featured-news-body-{$newsPost->id}",
                        ])
                    @elseif ($featuredNewsPreview !== null)
                        @include(public_theme_view('partials.content.body-preview'), [
                            'preview' => $featuredNewsPreview,
                            'id' => "featured-news-body-{$newsPost->id}",
                        ])
                    @endif

                    @if ($featuredNewsPreview?->isTruncated)
                        <button
                            type="button"
                            aria-controls="featured-news-body-{{ $newsPost->id }}"
                            aria-expanded="{{ $isNewsExpanded ? 'true' : 'false' }}"
                            wire:loading.attr="disabled"
                            wire:target="toggleFeaturedNews"
                            x-on:click="
                                const shouldScrollAfterUpdate = @js($isNewsExpanded);
                                $wire.toggleFeaturedNews().then(() => {
                                    if (shouldScrollAfterUpdate) {
                                        $nextTick(() => $refs.featuredArticle.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                                    }
                                });
                            "
                            class="text-sm font-semibold text-laac-accent transition hover:text-laac-accent-text disabled:cursor-wait disabled:opacity-60"
                        >
                            {{ $isNewsExpanded ? 'Show Less' : 'Show More' }}
                        </button>
                    @endif
                </div>
            @endif

            @unless ($isFirstHomepagePage && $loop->first && $newsPost->body !== null)
                <p class="mt-2 text-sm leading-6 text-laac-muted">
                    {{ $newsPost->excerpt ?: 'No excerpt has been prepared for this public post yet.' }}
                </p>
            @endunless
        </article>
    @empty
        <div class="mt-4">
            @include(public_theme_view('partials.content.empty-state'), [
                'message' => 'No published news is available yet. Future news posts will stack vertically across the full central content width.',
            ])
        </div>
    @endforelse

    @if ($latestNewsPosts->hasPages())
        <div class="mt-4">
            {{ $latestNewsPosts->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#homepage-news-list']) }}
        </div>
    @endif

    @include(public_theme_view('partials.content.list-loading'))
</section>
