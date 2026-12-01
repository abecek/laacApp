<section data-gallery-sidebar data-gallery class="laac-panel laac-gallery-preview">
    <h2 class="laac-section-label laac-gallery-preview-title">
        <a href="{{ public_route('gallery.index') }}" class="hover:underline focus-visible:underline">
            {{ __('Gallery') }}
        </a>
    </h2>

    @if (! empty($gallerySidebar['photos']))
        <div data-gallery-carousel data-gallery-autoplay-seconds="{{ config('gallery.sidebar_autoplay_seconds') }}"
            class="relative rounded-md bg-laac-canvas ring-1 ring-laac-border">
            <div aria-live="polite">
                @foreach ($gallerySidebar['photos'] as $photo)
                    <div data-gallery-slide @if (!$loop->first) hidden @endif>
                        <a href="{{ public_route('gallery.album', ['album' => $gallerySidebar['slug']]) }}"
                            data-gallery-photo data-gallery-original="{{ $photo['original'] }}"
                            class="block rounded-md hover:ring-1 hover:ring-laac-accent focus-visible:outline-2
                                focus-visible:outline-offset-2 focus-visible:outline-laac-accent">
                            <img src="{{ $photo['thumbnail'] }}" alt="{{ $photo['alt'] }}" loading="lazy" decoding="async"
                                width="{{ $photo['width'] }}" height="{{ $photo['height'] }}"
                                class="laac-gallery-preview-image h-auto w-full rounded-md">
                            <span class="sr-only">{{ $gallerySidebar['title'] }}</span>
                        </a>
                    </div>
                @endforeach
            </div>

            @if (count($gallerySidebar['photos']) > 1)
                @include(public_theme_view('partials.gallery-step-buttons'))
            @endif
        </div>
        <x-gallery-viewer :album-title="$gallerySidebar['title']" :photo-count="count($gallerySidebar['photos'])" />
    @else
        <p class="laac-gallery-preview-empty text-sm text-laac-muted">{{ __('No albums are available yet.') }}</p>
    @endif
</section>
