@if ($links)
    <ul class="space-y-1 ps-3 text-sm">
        @foreach ($links as $link)
            <li>
                {{ $link['label'] }}
                @if ($link['children'])
                    <ul class="ps-3">
                        @foreach ($link['children'] as $child)
                            <li>{{ $child['label'] }}</li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ul>
@endif
