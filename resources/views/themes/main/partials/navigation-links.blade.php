@if ($links)
    <ul class="laac-nav-list mt-2 space-y-2">
        @foreach ($links as $link)
            <li>
                <a href="{{ $link['url'] }}" class="laac-nav-link"
                    @if (public_current_link($link['url'])) aria-current="page" @endif
                    @if ($link['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                >{{ $link['label'] }}</a>
                @if ($link['children'] ?? [])
                    <div class="border-s border-laac-border ps-3">
                        @include(public_theme_view('partials.navigation-links'), [
                            'links' => array_map(fn ($child) => [...$child, 'children' => []], $link['children']),
                        ])
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
@endif
