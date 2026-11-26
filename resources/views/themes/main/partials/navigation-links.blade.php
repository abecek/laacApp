@if ($links)
    <ul class="mt-2 space-y-2">
        @foreach ($links as $link)
            <li>
                <a href="{{ $link['url'] }}" class="hover:text-amber-300"
                    @if ($link['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                >{{ $link['label'] }}</a>
                @if ($link['children'])
                    <div class="border-s border-stone-700 ps-3">
                        @include('themes.main.partials.navigation-links', [
                            'links' => array_map(fn ($child) => [...$child, 'children' => []], $link['children']),
                        ])
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
@endif
