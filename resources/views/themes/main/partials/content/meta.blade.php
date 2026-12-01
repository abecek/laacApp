@php
    /** @var \App\Application\Content\Data\PublicPostData|\App\Application\Content\Data\PublicPostDetailData $post */
    /** @var \Illuminate\View\ComponentAttributeBag|null $attributes */

    $attributes = $attributes ?? new Illuminate\View\ComponentAttributeBag();
@endphp

@if ($post->publishedAt !== null || $post->category !== null)
    <div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-3 text-xs uppercase tracking-wide text-laac-dim']) }}>
        @if ($post->publishedAt !== null)
            <time datetime="{{ $post->publishedAt->toDateString() }}">
                {{ $post->publishedAt->toFormattedDateString() }}
            </time>
        @endif

        @if ($post->category !== null)
            <span class="text-laac-accent">{{ $post->category->title }}</span>
        @endif
    </div>
@endif
