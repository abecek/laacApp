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
