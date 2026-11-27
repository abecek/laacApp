<section class="space-y-6">
    <h1 class="text-3xl font-bold text-stone-100">{{ __('Gallery') }}</h1>

    @if ($albums->isEmpty())
        <p class="rounded-lg border border-stone-700 px-4 py-5 text-sm text-stone-300">
            {{ __('No albums are available yet.') }}
        </p>
    @else
        <div class="grid items-start gap-4 sm:grid-cols-2">
            @foreach ($albums as $album)
                <a href="{{ public_route('gallery.album', ['album' => $album['slug']]) }}"
                    class="group overflow-hidden rounded-lg border border-stone-700 bg-stone-900/60
                        hover:border-amber-500 focus-visible:outline-2 focus-visible:outline-amber-300">
                    @if ($album['cover']['thumbnail'] ?? null)
                        <img src="{{ $album['cover']['thumbnail'] }}" alt="" loading="lazy" decoding="async"
                            width="{{ $album['cover']['width'] }}" height="{{ $album['cover']['height'] }}"
                            class="h-auto w-full bg-stone-950">
                    @endif
                    <div class="space-y-1 px-4 py-3">
                        <h2 class="wrap-anywhere font-semibold text-stone-100 group-hover:text-amber-300">
                            {{ $album['title'] }}
                        </h2>
                        @if ($album['description'])
                            <p class="line-clamp-2 text-sm text-stone-400">{{ $album['description'] }}</p>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>
        {{ $albums->links('themes.main.pagination.simple') }}
    @endif
</section>
