@php
    $linkClass = $mobileMenuLinks
        ? 'laac-nav-link block min-h-11 rounded px-3 py-2.5 wrap-anywhere hover:bg-laac-raised'
        : 'laac-nav-link';
    $dropdownLinkClass = $mobileMenuLinks
        ? $linkClass
        : 'laac-nav-link block rounded px-2 py-1 hover:bg-laac-raised';
@endphp

    @foreach ($publicNavigation['topbar']['links'] ?? [] as $item)
        @if ($item['children'])
            <details @class(['relative' => !$mobileMenuLinks])>
                <summary class="{{ $linkClass }} {{ $mobileMenuLinks ? '' : 'list-none' }}">
                    {{ $item['label'] }}
                </summary>
                <div @class([
                    'ml-3 border-l border-laac-border pl-2' => $mobileMenuLinks,
                    'absolute left-0 mt-2 min-w-48 rounded border border-laac-border bg-laac-canvas p-2 shadow-xl'
                        => !$mobileMenuLinks,
                ])>
                    @foreach ([$item, ...$item['children']] as $child)
                        <a
                            class="{{ $dropdownLinkClass }}"
                            href="{{ $child['url'] }}"
                            @if (public_current_link($child['url'])) aria-current="page" @endif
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
                @if (public_current_link($item['url'])) aria-current="page" @endif
                @if ($item['new_tab']) target="_blank" rel="noopener noreferrer" @endif
            >
                {{ $item['label'] }}
            </a>
        @endif
    @endforeach
