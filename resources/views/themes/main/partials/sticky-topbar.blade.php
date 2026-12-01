<nav aria-label="{{ __('Navigation') }}"
    class="relative border-b border-laac-border bg-laac-surface/95 shadow-lg shadow-laac-shadow/20 backdrop-blur">
    <div class="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-2 px-3 py-2
        text-sm lg:gap-3 lg:px-4 lg:py-3">
        @include(public_theme_view('partials.mobile-navigation'))

        <div class="hidden flex-wrap items-center gap-3 font-medium text-laac-strong lg:flex">
            @include(public_theme_view('partials.topbar-links'), ['mobileMenuLinks' => false])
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
                    'laac-badge min-h-11 px-2.5 py-1 uppercase hover:underline lg:min-h-0',
                    'laac-server-badge--online' => $gameServerResponds === true,
                    'laac-server-badge--offline' => $gameServerResponds === false,
                ])
                href="{{ public_route('characters.online') }}"
                title="{{ $gameServerStatusLabel }}"
            >
                <span>{{ __('Players online: :count', ['count' => $onlinePlayerCount ?? '—']) }}</span>
                <svg
                    class="size-5 shrink-0"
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
                    class="flex min-h-11 cursor-pointer list-none items-center gap-2 rounded border border-laac-border
                        px-3 py-1 text-laac-body hover:border-laac-accent hover:text-laac-accent lg:min-h-0"
                >
                    <span aria-hidden="true">{{ $publicLocalization['active']['flag'] }}</span>
                    <span class="sr-only">{{ __('Selected language:') }}</span>
                    <span>{{ $publicLocalization['active']['short_name'] }}</span>
                </summary>

                <div
                    class="laac-menu absolute right-0 z-10 mt-2 min-w-36 shadow-xl shadow-laac-shadow/30"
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
                                class="flex w-full items-center gap-2 rounded px-2 py-1 text-left text-laac-strong
                                    hover:bg-laac-raised hover:text-laac-accent
                                    disabled:cursor-default disabled:bg-laac-raised"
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
