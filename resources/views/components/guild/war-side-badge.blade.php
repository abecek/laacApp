@props(['side'])

<span @class(['inline-flex shrink-0 items-center rounded border px-2 py-0.5 text-xs font-semibold',
    'border-red-500/40 bg-red-950/40 text-red-200' => $side === 'one',
    'border-stone-600 bg-stone-800/60 text-stone-200' => $side !== 'one'])>
    {{ $side === 'one' ? __('Aggressor') : __('Defender') }}
</span>
