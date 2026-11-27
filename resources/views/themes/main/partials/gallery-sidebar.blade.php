<section data-gallery-sidebar data-gallery class="space-y-3 rounded border border-stone-700 bg-stone-900/90 p-4">
    <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
        <a href="{{ public_route('gallery.index') }}" class="hover:underline focus-visible:underline">
            {{ __('Gallery') }}
        </a>
    </h2>

    @if (! empty($gallerySidebar['photos']))
        <div data-gallery-carousel data-gallery-autoplay-seconds="{{ config('gallery.sidebar_autoplay_seconds') }}"
            class="relative rounded-md bg-stone-950 ring-1 ring-stone-700">
            <div aria-live="polite">
                @foreach ($gallerySidebar['photos'] as $photo)
                    <div data-gallery-slide @if (!$loop->first) hidden @endif>
                        <a href="{{ public_route('gallery.album', ['album' => $gallerySidebar['slug']]) }}"
                            data-gallery-photo data-gallery-original="{{ $photo['original'] }}"
                            class="block rounded-md hover:ring-1 hover:ring-amber-300 focus-visible:outline-2
                                focus-visible:outline-offset-2 focus-visible:outline-amber-300">
                            <img src="{{ $photo['thumbnail'] }}" alt="{{ $photo['alt'] }}" loading="lazy" decoding="async"
                                width="{{ $photo['width'] }}" height="{{ $photo['height'] }}"
                                class="h-auto w-full rounded-md">
                            <span class="sr-only">{{ $gallerySidebar['title'] }}</span>
                        </a>
                    </div>
                @endforeach
            </div>

            @if (count($gallerySidebar['photos']) > 1)
                @include('themes.main.partials.gallery-step-buttons')
            @endif
        </div>
        <x-gallery-viewer :album-title="$gallerySidebar['title']" :photo-count="count($gallerySidebar['photos'])" />
    @else
        <p class="text-sm text-stone-400">{{ __('No albums are available yet.') }}</p>
    @endif
</section>
