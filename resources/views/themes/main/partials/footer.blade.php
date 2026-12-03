<footer class="{{ $footerClass ?? 'border-t border-laac-border-soft bg-laac-canvas' }}">
    <div class="mx-auto flex w-full max-w-7xl flex-col gap-2 px-4 py-6 text-sm text-laac-muted sm:flex-row sm:items-center sm:justify-between">
        <p>{{ config('app.name', 'LAAC Account Maker') }}</p>
        @if (($showFooterNavigation ?? true) && ($publicNavigation['footer']['links'] ?? []))
            <nav class="flex flex-wrap gap-x-4 gap-y-2" aria-label="{{ __('Footer navigation') }}">
                @foreach ($publicNavigation['footer']['links'] as $item)
                    <div>
                        <a class="laac-nav-link" href="{{ $item['url'] }}"
                            @if (public_current_link($item['url'])) aria-current="page" @endif
                            @if ($item['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                        >{{ $item['label'] }}</a>
                        @if ($item['children'])
                            @include(public_theme_view('partials.navigation-links'), [
                                'links' => array_map(fn ($child) => [...$child, 'children' => []], $item['children']),
                            ])
                        @endif
                    </div>
                @endforeach
            </nav>
        @endif
        @if (config('themes.public.show_footer_version', true))
            <p class="laac-footer-version">{{ app(\App\Infrastructure\Release\LaacVersion::class)->current() }}</p>
        @endif
    </div>
</footer>
