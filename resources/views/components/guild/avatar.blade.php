@props(['guild'])

<div {{ $attributes->class(['grid size-32 shrink-0 place-items-center overflow-hidden rounded-lg
    border border-laac-accent-border/25 bg-laac-canvas/60 text-laac-accent']) }}>
    @if ($guild->avatar_path)
        <img width="128" height="128" alt="{{ __('Guild avatar') }}"
            src="{{ public_route('guilds.avatar', ['image' => pathinfo($guild->avatar_path, PATHINFO_FILENAME)]) }}"
            class="size-full object-cover">
    @else
        <svg class="size-16" aria-hidden="true" viewBox="0 0 24 24" fill="none"
            stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3 20 6v5c0 5-4 8-8 10-4-2-8-5-8-10V6l8-3Z" />
            <path d="M8 9h8M12 7v9m-3-3 3 3 3-3" />
        </svg>
    @endif
</div>
