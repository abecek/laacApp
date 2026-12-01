@php($navigation = $publicNavigation['sidebar'] ?? [])

@if (($navigation['links'] ?? []) || ($navigation['sections'] ?? []))
    <section class="laac-panel">
        @unless ($inMobileMenu ?? false)
            <h2 class="laac-section-label">
                {{ __('Navigation') }}
            </h2>
        @endunless
        <div @class([
            'space-y-5 text-sm text-laac-body',
            'mt-4' => !($inMobileMenu ?? false),
            'wrap-anywhere [&_a]:inline-flex [&_a]:min-h-11 [&_a]:items-center' => $inMobileMenu ?? false,
        ])>
            @foreach ($navigation['sections'] ?? [] as $section)
                <div>
                    <h3 class="font-semibold text-laac-text">{{ $section['label'] }}</h3>
                    @include(public_theme_view('partials.navigation-links'), ['links' => $section['links']])
                </div>
            @endforeach
            @include(public_theme_view('partials.navigation-links'), ['links' => $navigation['links'] ?? []])
        </div>
    </section>
@endif
