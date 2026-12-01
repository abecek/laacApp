<section class="space-y-6">
    <h1 class="text-3xl font-bold text-laac-heading">{{ __('Gallery') }}</h1>

    @if ($albums->isEmpty())
        <p class="rounded-lg border border-laac-border px-4 py-5 text-sm text-laac-body">
            {{ __('No albums are available yet.') }}
        </p>
    @else
        <div class="grid items-start gap-4 sm:grid-cols-2">
            @foreach ($albums as $album)
                <a href="{{ public_route('gallery.album', ['album' => $album['slug']]) }}"
                    class="group overflow-hidden rounded-lg border border-laac-border bg-laac-surface/60
                        hover:border-laac-accent-border focus-visible:outline-2 focus-visible:outline-laac-accent">
                    @if ($album['cover']['thumbnail'] ?? null)
                        <img src="{{ $album['cover']['thumbnail'] }}" alt="" loading="lazy" decoding="async"
                            width="{{ $album['cover']['width'] }}" height="{{ $album['cover']['height'] }}"
                            class="h-auto w-full bg-laac-canvas">
                    @endif
                    <div class="space-y-1 px-4 py-3">
                        <h2 class="wrap-anywhere font-semibold text-laac-heading group-hover:text-laac-accent">
                            {{ $album['title'] }}
                        </h2>
                        @if ($album['description'])
                            <p class="line-clamp-2 text-sm text-laac-muted">{{ $album['description'] }}</p>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>
        {{ $albums->links(public_theme_view('pagination.simple')) }}
    @endif
</section>
