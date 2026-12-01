@props([
    'house',
    'compactNextRent' => false,
    'hideProtectionDeadline' => false,
    'highlightOverdue' => false,
    'showProtectionTooltip' => false,
])

@php
    $bill = $house->activeRentBill;
@endphp
@if ($bill !== null && in_array($bill->state, ['overdue', 'review', 'awaiting_repossession'], true))
    <p class="text-laac-accent-text">
        <span @class(['text-laac-danger-marker' => $highlightOverdue])>{{ __('Overdue rent: :amount gold', [
            'amount' => number_format($bill->amount),
        ]) }}</span>
        @if ($bill->next_attempt_at !== null)
            · {{ __('Next attempt: :date UTC', ['date' => gmdate('Y-m-d H:i', $bill->next_attempt_at)]) }}
        @elseif ($bill->state === 'review')
            · {{ __('Administrator verification required') }}
        @elseif ($bill->state === 'awaiting_repossession')
            · {{ __('Awaiting return to the primary market') }}
        @elseif (! $hideProtectionDeadline && $bill->protected_until !== null)
            · <span class="inline-flex items-center gap-1 align-middle">
                <span>{{ __('Protection ends: :date UTC', ['date' => gmdate('Y-m-d H:i', $bill->protected_until)]) }}</span>
                @if ($showProtectionTooltip)
                    <x-house.rent-protection-tooltip :$house :tooltip-id="'house-detail-rent-protection-'.$house->id" />
                @endif
            </span>
        @endif
    </p>
@elseif ($house->next_rent_at !== null && $house->getEffectiveRent() > 0)
    <p @class(['text-laac-body', 'translate-y-[3px] text-xs' => $compactNextRent])>
        {{ __('Next rent: :amount gold · :date UTC', [
            'amount' => number_format($bill?->amount ?? $house->getEffectiveRent()),
            'date' => gmdate('Y-m-d H:i', $house->next_rent_at),
        ]) }}
    </p>
@endif
