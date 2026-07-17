<section class="rounded border border-stone-700 bg-stone-900/90 p-4">
    <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
        {{ __('Navigation') }}
    </h2>
    <div class="mt-4 space-y-5 text-sm text-stone-300">
        <div>
            <h3 class="font-semibold text-stone-100">{{ __('Content') }}</h3>
            <ul class="mt-2 space-y-2">
                <li><a class="hover:text-amber-300" href="{{ public_route('news.index') }}">{{ __('News') }}</a></li>
                <li><a class="hover:text-amber-300" href="{{ public_route('changelog.index') }}">{{ __('Changelog') }}</a></li>
            </ul>
        </div>

        <div>
            <h3 class="font-semibold text-stone-100">{{ __('World') }}</h3>
            <ul class="mt-2 space-y-2">
                <li><a class="hover:text-amber-300" href="#">{{ __('Characters') }}</a></li>
                <li><a class="hover:text-amber-300" href="#">{{ __('Highscores') }}</a></li>
                <li><a class="hover:text-amber-300" href="#">{{ __('Guilds') }}</a></li>
                <li><a class="hover:text-amber-300" href="#">{{ __('Houses') }}</a></li>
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
    </div>
</section>
