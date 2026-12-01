<section x-data x-on:visibilitychange.document="if (!document.hidden) $wire.$refresh()"
    class="laac-panel min-w-0 space-y-3">
    <h2 class="laac-section-label">{{ __('My houses') }}</h2>
    <ul class="space-y-2 text-sm">
        @php
            $showRent = config('game-houses.rent.enabled') && config('game-houses.mode') === 'read_write';
        @endphp
        @forelse ($houses as $house)
            @php
                $bill = $house->activeRentBill;
                $protectionDeadline = $showRent && $bill?->state === 'overdue' && $bill->next_attempt_at === null
                    ? $bill->protected_until
                    : null;
            @endphp
            <li class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="min-w-0 wrap-anywhere">
                        <a class="font-semibold text-laac-accent-text hover:text-laac-accent-heading"
                            href="{{ public_route('houses.show', ['houseId' => $house->id]) }}">{{ $house->name }}</a>
                        @if ($house->owner_character_url)
                            <span class="font-semibold text-laac-text">(<a class="hover:text-laac-accent"
                                href="{{ $house->owner_character_url }}">{{ $house->owner_character_name }}</a>)</span>
                        @else
                            <span class="font-semibold text-laac-text">({{ $house->owner_character_name }})</span>
                        @endif
                    </span>
                    <span class="text-laac-muted">· {{ number_format($house->size) }} sqm</span>
                    @if ($house->activeAuction?->market === 'resale' && in_array($house->activeAuction->state, ['open', 'settling'], true))
                        <span class="rounded-full border border-laac-accent-border/30 bg-laac-accent-surface/30 px-2 py-0.5 text-xs text-laac-accent-text">
                            {{ __('Sale in progress') }}
                        </span>
                    @endif
                    @if ($showRent)
                        <x-house.rent-status :$house compact-next-rent highlight-overdue
                            :hide-protection-deadline="$protectionDeadline !== null" />
                    @endif
                </div>
                @if (config('game-houses.mode') === 'read_write' && $house->ownership_revision !== null && !$house->market_held)
                    <a class="ml-auto inline-flex min-h-11 items-center text-laac-accent hover:text-laac-accent-heading"
                        href="{{ public_route('houses.show', ['houseId' => $house->id]) }}">{{ __('Manage house') }}</a>
                @endif
                @if ($protectionDeadline !== null)
                    <div class="flex w-full items-center justify-end gap-1 text-xs text-laac-accent-text">
                        <span>{{ __('Protection ends: :date UTC', ['date' => gmdate('Y-m-d H:i', $protectionDeadline)]) }}</span>
                        <x-house.rent-protection-tooltip :$house :tooltip-id="'house-rent-protection-'.$house->id" />
                    </div>
                @endif
            </li>
        @empty
            <li class="text-laac-muted">{{ __('No houses found.') }}</li>
        @endforelse
    </ul>
</section>
