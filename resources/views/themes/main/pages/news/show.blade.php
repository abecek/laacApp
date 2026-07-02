<article>
    <p class="text-sm font-semibold uppercase tracking-wide text-amber-300">News</p>
    <h2 class="mt-3 text-2xl font-bold text-white">{{ $post->title }}</h2>

    <div class="mt-3 flex flex-wrap items-center gap-3 text-sm text-stone-400">
        @if ($post->publishedAt !== null)
            <time datetime="{{ $post->publishedAt->toDateString() }}">{{ $post->publishedAt->toFormattedDateString() }}</time>
        @endif

        @if ($post->category !== null)
            <span class="text-amber-300">{{ $post->category->title }}</span>
        @endif
    </div>

    @if ($post->excerpt !== null)
        <p class="mt-5 rounded border border-stone-700 p-4 text-sm leading-6 text-stone-300">{{ $post->excerpt }}</p>
    @endif

    <div class="mt-6 whitespace-pre-line text-sm leading-7 text-stone-300">{{ $post->body }}</div>

    @if ($post->body === null || $post->body === '')
        <p class="mt-6 text-sm leading-6 text-stone-500">No body content has been prepared for this news post yet.</p>
    @endif

    <p class="mt-8">
        <a class="text-sm font-medium text-amber-300 hover:text-amber-200" href="{{ route('news.index') }}">Back to news</a>
    </p>
</article>
