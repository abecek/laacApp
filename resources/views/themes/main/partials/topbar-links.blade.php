@php
    $linkClass = $mobileMenuLinks
        ? 'block min-h-11 rounded px-3 py-2.5 wrap-anywhere hover:bg-stone-800 hover:text-amber-300'
        : 'hover:text-amber-300';
    $dropdownLinkClass = $mobileMenuLinks
        ? $linkClass
        : 'block rounded px-2 py-1 hover:bg-stone-800 hover:text-amber-300';
@endphp

    @foreach ($publicNavigation['topbar']['links'] ?? [] as $item)
        @if ($item['children'])
            <details @class(['relative' => !$mobileMenuLinks])>
                <summary class="{{ $linkClass }} {{ $mobileMenuLinks ? '' : 'list-none' }}">
                    {{ $item['label'] }}
                </summary>
                <div @class([
                    'ml-3 border-l border-stone-700 pl-2' => $mobileMenuLinks,
                    'absolute left-0 mt-2 min-w-48 rounded border border-stone-700 bg-stone-950 p-2 shadow-xl'
                        => !$mobileMenuLinks,
                ])>
                    @foreach ([$item, ...$item['children']] as $child)
                        <a
                            class="{{ $dropdownLinkClass }}"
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
                class="{{ $linkClass }}"
                href="{{ $item['url'] }}"
                @if ($item['new_tab']) target="_blank" rel="noopener noreferrer" @endif
            >
                {{ $item['label'] }}
            </a>
        @endif
    @endforeach
