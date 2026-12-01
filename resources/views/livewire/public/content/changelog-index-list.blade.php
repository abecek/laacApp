@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Application\Content\Data\PublicPostData> $posts */
@endphp

<div id="changelog-index-list" class="relative scroll-mt-24">
    <div class="mt-6 space-y-4">
        @forelse ($posts as $post)
            @include(public_theme_view('partials.content.post-card'), [
                'post' => $post,
                'url' => public_route('changelog.show', $post->slug),
                'fallbackExcerpt' => 'No excerpt has been prepared for this changelog entry yet.',
            ])
        @empty
            @include(public_theme_view('partials.content.empty-state'), [
                'message' => 'No published changelog entries are available yet.',
            ])
        @endforelse
    </div>

    @if ($posts->hasPages())
        <div class="mt-6">
            {{ $posts->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#changelog-index-list']) }}
        </div>
    @endif

    @include(public_theme_view('partials.content.list-loading'))
</div>
