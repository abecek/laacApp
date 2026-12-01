@props(['side'])

<span @class(['laac-badge shrink-0', 'laac-war-side--aggressor' => $side === 'one'])>
    {{ $side === 'one' ? __('Aggressor') : __('Defender') }}
</span>
