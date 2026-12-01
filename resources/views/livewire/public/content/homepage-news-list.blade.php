@php
    /** @var bool $isNewsExpanded */
    /** @var \App\Application\Content\Data\ContentBodyPreviewData|null $featuredNewsPreview */
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Application\Content\Data\PublicPostData> $latestNewsPosts */

    $isFirstHomepagePage = $latestNewsPosts->currentPage() === 1;
@endphp

<section id="homepage-news-list" class="laac-home-news relative scroll-mt-24 rounded border border-laac-border p-4">
    <h2 class="laac-home-news-title text-2xl font-bold text-laac-heading">{{ __('Latest News') }}</h2>

    @forelse ($latestNewsPosts as $newsPost)
        @php($isFeatured = $isFirstHomepagePage && $loop->first)
        <article
            @if ($isFeatured && $featuredNewsPreview?->isTruncated)
                x-data
                x-ref="featuredArticle"
            @endif
            @class([
                'laac-home-news-post scroll-mt-24 first:pt-0',
                'laac-home-news-featured' => $isFeatured,
                'laac-home-news-expanded' => $isFeatured && $isNewsExpanded,
            ])
        >
            <div class="laac-home-news-copy min-w-0">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                    <h3 class="font-semibold text-laac-text">
                        <a class="transition hover:text-laac-accent" href="{{ public_route('news.show', $newsPost->slug) }}">
                            {{ $newsPost->title }}
                        </a>
                    </h3>

                    @include(public_theme_view('partials.content.meta'), ['post' => $newsPost, 'attributes' => new Illuminate\View\ComponentAttributeBag(['class' => 'sm:justify-end'])])
                </div>

                @if ($isFeatured && $newsPost->body !== null)
                    <div class="mt-3 space-y-3">
                        @if ($isNewsExpanded)
                            @include(public_theme_view('partials.content.body'), [
                                'body' => $newsPost->body,
                                'bodyFormat' => $newsPost->localization->bodyFormat,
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
                                class="laac-home-news-toggle text-sm font-semibold transition disabled:cursor-wait disabled:opacity-60"
                            >
                                {{ $isNewsExpanded ? __('Show Less') : __('Show More') }}
                            </button>
                        @endif
                    </div>
                @endif

                @if ($newsPost->excerpt && ! ($isFeatured && $newsPost->body !== null))
                    <p class="mt-2 text-sm leading-6 text-laac-muted">{{ $newsPost->excerpt }}</p>
                @endif
            </div>
        </article>
    @empty
        <div class="mt-4">
            @include(public_theme_view('partials.content.empty-state'), [
                'message' => __('No published news is available yet.'),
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
