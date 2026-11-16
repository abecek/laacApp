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
        @if ($publicNavigation['sidebar'] ?? [])
            <ul class="space-y-2">
                @foreach ($publicNavigation['sidebar'] as $item)
                    <li>
                        <a
                            class="font-semibold text-stone-100 hover:text-amber-300"
                            href="{{ $item['url'] }}"
                            @if ($item['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                        >
                            {{ $item['label'] }}
                        </a>
                        @if ($item['children'])
                            <ul class="mt-2 space-y-2 border-l border-stone-700 pl-3">
                                @foreach ($item['children'] as $child)
                                    <li>
                                        <a
                                            class="hover:text-amber-300"
                                            href="{{ $child['url'] }}"
                                            @if ($child['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                                        >
                                            {{ $child['label'] }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
        <div>
            <h3 class="font-semibold text-stone-100">{{ __('Content') }}</h3>
            <ul class="mt-2 space-y-2">
                <li><a class="hover:text-amber-300" href="{{ public_route('news.index') }}">{{ __('News') }}</a></li>
                <li>
                    <a class="hover:text-amber-300" href="{{ public_route('changelog.index') }}">
                        {{ __('Changelog') }}
                    </a>
                </li>
            </ul>
        </div>

        <div>
            <h3 class="font-semibold text-stone-100">{{ __('World') }}</h3>
            <ul class="mt-2 space-y-2">
                <li>
                    <a class="hover:text-amber-300" href="{{ public_route('characters.online') }}">
                        {{ __('Players online') }}
                    </a>
                </li>
                <li>
                    <a class="hover:text-amber-300" href="{{ public_route('characters.index') }}">
                        {{ __('Characters') }}
                    </a>
                </li>
                <li>
                    <a class="hover:text-amber-300" href="{{ public_route('characters.highscores') }}">
                        {{ __('Highscores') }}
                    </a>
                </li>
                <li>
                    <a class="hover:text-amber-300" href="{{ public_route('characters.deaths') }}">
                        {{ __('Recent deaths') }}
                    </a>
                </li>
                @if (config('game-guilds.enabled'))
                    <li><a class="hover:text-amber-300" href="{{ public_route('guilds.index') }}">
                        {{ __('Guilds') }}</a></li>
                    @if (config('game-guilds.wars_enabled'))
                        <li><a class="hover:text-amber-300" href="{{ public_route('guilds.wars') }}">
                            {{ __('Guild wars') }}</a></li>
                    @endif
                @endif
                @if (config('game-houses.enabled'))
                    <li><a class="hover:text-amber-300" href="{{ public_route('houses.index') }}">{{ __('Houses') }}</a></li>
                @endif
            </ul>
        </div>

        <div>
            <h3 class="font-semibold text-stone-100">{{ __('Library') }}</h3>
            <ul class="mt-2 space-y-2">
                <li><a class="hover:text-amber-300" href="#">{{ __('Server Info') }}</a></li>
                <li><a class="hover:text-amber-300" href="#">{{ __('Spells') }}</a></li>
                <li><a class="hover:text-amber-300" href="#">{{ __('Creatures') }}</a></li>
                <li><a class="hover:text-amber-300" href="#">{{ __('FAQ') }}</a></li>
            </ul>
        </div>
        @endif
    </div>
</section>
