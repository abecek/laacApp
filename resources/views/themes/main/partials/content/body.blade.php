@php
    /** @var string|null $body */
    /** @var string $emptyMessage */
@endphp

@if ($body !== null && $body !== '')
    <div class="mt-6 rounded border border-stone-800 bg-stone-950/30 p-4 whitespace-pre-line text-sm leading-7 text-stone-300">
        {{ $body }}
    </div>
@else
    <p class="mt-6 text-sm leading-6 text-stone-500">{{ $emptyMessage }}</p>
@endif
