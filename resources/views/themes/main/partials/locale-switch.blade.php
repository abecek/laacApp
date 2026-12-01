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
                action="{{ app(\App\Application\Theme\PublicThemePreview::class)->url('locale.switch', ['locale' => $localeOption['code']]) }}"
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
