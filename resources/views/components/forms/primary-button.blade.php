@props(['type' => 'submit', 'variant' => 'primary'])

<button type="{{ $type }}" {{ $attributes->class([
    'inline-flex min-h-11 items-center justify-center rounded border px-4 py-2 text-sm font-semibold
        disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-2',
    'border-amber-500/50 bg-amber-950/30 text-amber-200 hover:border-amber-300
        focus-visible:outline-amber-300' => $variant !== 'danger',
    'border-red-500/50 bg-red-950/30 text-red-200 hover:border-red-300
        focus-visible:outline-red-300' => $variant === 'danger',
]) }}>{{ $slot }}</button>
