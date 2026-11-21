@props(['type' => 'info'])

@php
    $kind = in_array($type, ['info', 'success', 'warning', 'error'], true) ? $type : 'info';
@endphp

<div role="{{ $kind === 'error' ? 'alert' : 'status' }}" data-feedback-type="{{ $kind }}"
    {{ $attributes->class([
        'flex min-w-0 items-start gap-3 rounded-lg border p-4 text-sm leading-6',
        'border-sky-700 bg-sky-950/30 text-sky-200' => $kind === 'info',
        'border-emerald-700 bg-emerald-950/40 text-emerald-200' => $kind === 'success',
        'border-amber-700 bg-amber-950/30 text-amber-200' => $kind === 'warning',
        'border-red-700 bg-red-950/40 text-red-200' => $kind === 'error',
    ]) }}>
    <svg class="mt-0.5 size-5 shrink-0" aria-hidden="true" viewBox="0 0 24 24" fill="none"
        stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="9" />
        @if ($kind === 'success')
            <path d="m8 12 3 3 5-6" />
        @elseif ($kind === 'info')
            <path d="M12 11v5M12 7.5h.01" />
        @else
            <path d="M12 7v6M12 16.5h.01" />
        @endif
    </svg>
    <div class="min-w-0 wrap-anywhere">{{ $slot }}</div>
</div>
