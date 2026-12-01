@props(['type' => 'info'])

@php
    $kind = in_array($type, ['info', 'success', 'warning', 'error'], true) ? $type : 'info';
@endphp

<div role="{{ $kind === 'error' ? 'alert' : 'status' }}" data-feedback-type="{{ $kind }}"
    {{ $attributes->class([
        'laac-feedback flex min-w-0 items-start gap-3 text-sm leading-6',
        'laac-state-info' => $kind === 'info',
        'laac-state-success' => $kind === 'success',
        'laac-state-warning' => $kind === 'warning',
        'laac-state-danger' => $kind === 'error',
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
