<ul @class(['harbor-navigation', 'flex flex-wrap' => $desktop, 'space-y-1' => ! $desktop])>
    @foreach ($items as $item)
        <li class="min-w-0">
            @if ($item['children'])
                <details
                    @if ($desktop) data-harbor-dropdown @endif
                    class="harbor-nav-group"
                >
                    <summary class="harbor-topbar-item flex cursor-pointer list-none items-center gap-2 wrap-anywhere">
                        {{ $item['label'] }}
                        <x-heroicon-o-chevron-down class="size-4 shrink-0" aria-hidden="true" />
                    </summary>
                    <div class="harbor-dropdown laac-menu theme-scrollbar">
                        @include(public_theme_view('partials.navigation-links'), [
                            'links' => $item['url']
                                ? [[...$item, 'children' => []], ...$item['children']]
                                : $item['children'],
                        ])
                    </div>
                </details>
            @else
                <a href="{{ $item['url'] }}" class="harbor-topbar-item block wrap-anywhere"
                    @if (public_current_link($item['url'])) aria-current="page" @endif
                    @if ($item['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                >{{ $item['label'] }}</a>
            @endif
        </li>
    @endforeach
</ul>
