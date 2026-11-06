<nav class="sticky top-0 z-30 border-b border-stone-700 bg-stone-900/95 shadow-lg shadow-black/20 backdrop-blur">
    <div class="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
        <div class="flex flex-wrap items-center gap-3 font-medium text-stone-200">
            @if ($publicNavigation['topbar'] ?? [])
                @foreach ($publicNavigation['topbar'] as $item)
                    @if ($item['children'])
                        <details class="group relative">
                            <summary class="cursor-pointer list-none hover:text-amber-300">
                                {{ $item['label'] }}
                            </summary>
                            <div
                                class="absolute left-0 mt-2 min-w-48 rounded border border-stone-700
                                    bg-stone-950 p-2 shadow-xl"
                            >
                                @foreach ($item['children'] as $child)
                                    <a
                                        class="block rounded px-2 py-1 hover:bg-stone-800 hover:text-amber-300"
                                        href="{{ $child['url'] }}"
                                        @if ($child['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                                    >
                                        {{ $child['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </details>
                    @else
                        <a
                            class="hover:text-amber-300"
                            href="{{ $item['url'] }}"
                            @if ($item['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                        >
                            {{ $item['label'] }}
                        </a>
                    @endif
                @endforeach
            @else
            <a class="hover:text-amber-300" href="{{ public_route('home') }}">{{ __('Home') }}</a>
            <a class="hover:text-amber-300" href="#">{{ __('Downloads') }}</a>
            <a class="hover:text-amber-300" href="#">{{ __('Community') }}</a>
            <a
                class="hover:text-amber-300"
                href="{{ auth()->check() ? public_route('account.support.index') : public_route('support.index') }}"
            >
                {{ __('Support') }}
            </a>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-3">
            @php
                $gameServerStatusLabel = match ($gameServerResponds) {
                    true => __('Game server is responding'),
                    false => __('Game server is not responding'),
                    null => __('Game server status unknown'),
                };
            @endphp
            <a
                @class([
                    'inline-flex items-center gap-2 rounded border px-2.5 py-1
                        text-xs font-semibold uppercase shadow-inner hover:underline',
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
                    class="flex cursor-pointer list-none items-center gap-2 rounded border border-stone-700 px-3 py-1
                        text-stone-300 hover:border-amber-300 hover:text-amber-300"
                >
                    <span aria-hidden="true">{{ $publicLocalization['active']['flag'] }}</span>
                    <span class="sr-only">{{ __('Selected language:') }}</span>
                    <span>{{ $publicLocalization['active']['short_name'] }}</span>
                </summary>

                <div
                    class="absolute right-0 mt-2 min-w-36 rounded border border-stone-700 bg-stone-950 p-2 shadow-xl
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
