@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Application\Content\Data\PublicPostData> $posts */
@endphp

<div id="news-index-list" class="relative scroll-mt-24">
    <div class="mt-6 space-y-4">
        @forelse ($posts as $post)
            @include('themes.main.partials.content.post-card', [
                'post' => $post,
                'url' => public_route('news.show', $post->slug),
                'fallbackExcerpt' => 'No excerpt has been prepared for this news post yet.',
            ])
        @empty
            @include('themes.main.partials.content.empty-state', [
                'message' => 'No published news is available yet.',
            ])
        @endforelse
    </div>

    @if ($posts->hasPages())
        <div class="mt-6">
            {{ $posts->links('themes.main.pagination.livewire', ['scrollTo' => '#news-index-list']) }}
        </div>
    @endif

    @include('themes.main.partials.content.list-loading')
</div>
