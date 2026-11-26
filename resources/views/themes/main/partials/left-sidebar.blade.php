@php($navigation = $publicNavigation['sidebar'] ?? [])

@if (($navigation['links'] ?? []) || ($navigation['sections'] ?? []))
    <section class="rounded border border-stone-700 bg-stone-900/90 p-4">
        @unless ($inMobileMenu ?? false)
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
                {{ __('Navigation') }}
            </h2>
        @endunless
        <div @class([
            'space-y-5 text-sm text-stone-300',
            'mt-4' => !($inMobileMenu ?? false),
            'wrap-anywhere [&_a]:inline-flex [&_a]:min-h-11 [&_a]:items-center' => $inMobileMenu ?? false,
        ])>
            @foreach ($navigation['sections'] ?? [] as $section)
                <div>
                    <h3 class="font-semibold text-stone-100">{{ $section['label'] }}</h3>
                    @include('themes.main.partials.navigation-links', ['links' => $section['links']])
                </div>
            @endforeach
            @include('themes.main.partials.navigation-links', ['links' => $navigation['links'] ?? []])
        </div>
    </section>
@endif
