@props(['href'])

<a href="{{ $href }}" {{ $attributes->class(['inline-flex min-h-11 items-center justify-center rounded
    border border-amber-500/50 bg-amber-950/30 px-4 py-2 text-sm font-semibold text-amber-200
    hover:border-amber-300 focus-visible:outline-2 focus-visible:outline-amber-300']) }}>{{ $slot }}</a>
