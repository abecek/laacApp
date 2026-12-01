<section class="space-y-6" data-gallery>
    <header class="space-y-2">
        @if ($preview ?? false)
            <p class="text-sm font-medium text-laac-accent">{{ __('Private gallery preview') }}</p>
        @endif
        <div class="flex items-center justify-between gap-3">
            <h1 class="min-w-0 wrap-anywhere text-3xl font-bold text-laac-heading">{{ $album['title'] }}</h1>
            @unless ($preview ?? false)
                @include(public_theme_view('partials.content.back-link'), ['url' => $backUrl, 'wrapperClass' => 'm-0 shrink-0'])
            @endunless
        </div>
        @if ($album['description'])
            <p class="whitespace-pre-line text-sm leading-6 text-laac-body">{{ $album['description'] }}</p>
        @endif
    </header>

    @if ($photos->isEmpty())
        <p class="text-sm text-laac-body">{{ __('No photos are available yet.') }}</p>
    @else
        <div class="grid grid-cols-2 items-start gap-3 xl:grid-cols-3">
            @foreach ($photos as $photo)
                @if ($photo['thumbnail'] && $photo['original'])
                    <a href="{{ $photo['original'] }}" data-gallery-photo
                        class="block overflow-hidden rounded-lg border border-laac-border bg-laac-canvas
                            hover:border-laac-accent-border focus-visible:outline-2 focus-visible:outline-laac-accent">
                        <img src="{{ $photo['thumbnail'] }}" alt="{{ $photo['alt'] }}" loading="lazy" decoding="async"
                            width="{{ $photo['width'] }}" height="{{ $photo['height'] }}" class="h-auto w-full">
                    </a>
                @endif
            @endforeach
        </div>
        {{ $photos->links(public_theme_view('pagination.simple')) }}

        <x-gallery-viewer :album-title="$album['title']" :photo-count="$photos->count()" />
    @endif
</section>
