@inject('payers', 'App\Application\GameHouse\Rent\ResolveHouseRentPayer')
@props(['house'])

@php
    $bill = $house->activeRentBill;
@endphp
@if ($bill !== null && $bill->ownership_key === $payers->getOwnershipKey($house)
    && in_array($bill->state, ['overdue', 'review', 'awaiting_repossession'], true))
    <x-house.rent-status :$house show-protection-tooltip />
@else
    <p class="text-stone-300">{{ __('No overdue rent.') }}</p>
@endif
