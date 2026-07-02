<article>
    <p class="text-sm font-semibold uppercase tracking-wide text-amber-300">Changelog</p>
    <h2 class="mt-3 text-2xl font-bold text-white">{{ $post->title }}</h2>

    @if ($post->publishedAt !== null)
        <time class="mt-3 block text-sm text-stone-400" datetime="{{ $post->publishedAt->toDateString() }}">
            {{ $post->publishedAt->toFormattedDateString() }}
        </time>
    @endif

    @if ($post->excerpt !== null)
        <p class="mt-5 rounded border border-stone-700 p-4 text-sm leading-6 text-stone-300">{{ $post->excerpt }}</p>
    @endif

    <div class="mt-6 whitespace-pre-line text-sm leading-7 text-stone-300">{{ $post->body }}</div>

    @if ($post->body === null || $post->body === '')
        <p class="mt-6 text-sm leading-6 text-stone-500">No body content has been prepared for this changelog entry yet.</p>
    @endif

    <p class="mt-8">
        <a class="text-sm font-medium text-amber-300 hover:text-amber-200" href="{{ route('changelog.index') }}">Back to changelog</a>
    </p>
</article>
