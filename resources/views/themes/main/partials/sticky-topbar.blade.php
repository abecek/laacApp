<nav aria-label="{{ __('Navigation') }}"
    class="relative border-b border-stone-700 bg-stone-900/95 shadow-lg shadow-black/20 backdrop-blur">
    <div class="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-2 px-3 py-2
        text-sm lg:gap-3 lg:px-4 lg:py-3">
        @include('themes.main.partials.mobile-navigation')

        <div class="hidden flex-wrap items-center gap-3 font-medium text-stone-200 lg:flex">
            @include('themes.main.partials.topbar-links', ['mobileMenuLinks' => false])
        </div>

        <div class="flex min-w-0 flex-wrap items-center gap-2 lg:gap-3">
            @php
                $gameServerStatusLabel = match ($gameServerResponds) {
                    true => __('Game server is responding'),
                    false => __('Game server is not responding'),
                    null => __('Game server status unknown'),
                };
            @endphp
            <a
                @class([
                    'inline-flex min-h-11 items-center gap-2 rounded border px-2.5 py-1
                        text-xs font-semibold uppercase shadow-inner hover:underline lg:min-h-0',
                    'border-emerald-400/60 bg-emerald-950 text-emerald-200 shadow-emerald-500/20'
                        => $gameServerResponds === true,
                    'border-red-400/60 bg-red-950 text-red-200 shadow-red-500/20' => $gameServerResponds === false,
                    'border-stone-500/60 bg-stone-950 text-stone-300 shadow-stone-500/20' => $gameServerResponds === null,
                ])
                href="{{ public_route('characters.online') }}"
                title="{{ $gameServerStatusLabel }}"
            >
                <span>{{ __('Players online: :count', ['count' => $onlinePlayerCount ?? '—']) }}</span>
                <svg
                    class="size-5 shrink-0 text-amber-200"
                    aria-hidden="true"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <circle cx="12" cy="12" r="8.5" />
                    @if ($gameServerResponds === true)
                        <path d="m8.5 12 2.5 2.5 4.5-5" />
                    @elseif ($gameServerResponds === false)
                        <path d="m9.5 9.5 5 5m0-5-5 5" />
                    @else
                        <path d="M9.5 9a2.5 2.5 0 1 1 4 2c-1 .7-1.5 1-1.5 2m0 3h.01" />
                    @endif
                </svg>
                <span class="sr-only">({{ $gameServerStatusLabel }})</span>
            </a>

            @unless ($publicLocalization['is_preview'] ?? false)
            <details class="group relative">
                <summary
                    class="flex min-h-11 cursor-pointer list-none items-center gap-2 rounded border border-stone-700
                        px-3 py-1 text-stone-300 hover:border-amber-300 hover:text-amber-300 lg:min-h-0"
                >
                    <span aria-hidden="true">{{ $publicLocalization['active']['flag'] }}</span>
                    <span class="sr-only">{{ __('Selected language:') }}</span>
                    <span>{{ $publicLocalization['active']['short_name'] }}</span>
                </summary>

                <div
                    class="absolute right-0 z-10 mt-2 min-w-36 rounded border border-stone-700 bg-stone-950 p-2 shadow-xl
                        shadow-black/30"
                >
                    @foreach ($publicLocalization['switch_options'] as $localeOption)
                        <form
                            method="POST"
                            action="{{ route('locale.switch', ['locale' => $localeOption['code']]) }}"
                            x-data
                            x-on:submit="$el.elements.redirect_to.value =
                                window.highscoreLocaleTarget($el.elements.redirect_to.value)"
                        >
                            @csrf
                            <input name="redirect_to" type="hidden" value="{{ $localeOption['url'] }}">
                            <button
                                class="flex w-full items-center gap-2 rounded px-2 py-1 text-left text-stone-200
                                    hover:bg-stone-800 hover:text-amber-300
                                    disabled:cursor-default disabled:bg-stone-800"
                                type="submit"
                                @disabled($localeOption['active'])
                                @if ($localeOption['active']) aria-current="page" @endif
                            >
                                <span aria-hidden="true">{{ $localeOption['flag'] }}</span>
                                <span>{{ $localeOption['name'] }}</span>
                            </button>
                        </form>
                    @endforeach
                </div>
            </details>
            @endunless
        </div>
    </div>
</nav>
