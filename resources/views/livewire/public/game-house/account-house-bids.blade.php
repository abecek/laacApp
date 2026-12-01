<section id="my-house-bids" x-data
    x-init="if (new URL(window.location.href).searchParams.get('section') === 'my-house-bids') $nextTick(() => $el.scrollIntoView({ block: 'start' }))"
    class="laac-panel laac-panel--inset min-w-0 scroll-mt-24 space-y-4">
    <h2 class="laac-section-label">{{ __('My house bids') }}</h2>
    <p class="text-xs text-laac-dim">{{ __('Showing up to 20 latest bid entries.') }}</p>
    <div x-data="boundedItemList({{ $visibleBids }})" x-on:resize.window="measure()">
    <div x-ref="items" class="theme-scrollbar min-w-0 space-y-3 overflow-y-auto pr-2 focus-visible:outline-2 focus-visible:outline-laac-accent"
        style="max-height: {{ $visibleBids * 10 }}rem" tabindex="0" role="region" aria-label="{{ __('My house bids') }}">
    @forelse ($holds as $hold)
        @php
            $auction = $auctions->get($hold->auction_id);
            $bid = $hold->latestBid;
            $unconfirmedAmount = in_array($hold->state, ['reserving', 'rejected'], true);
            $outbid = $hold->amount > 0 && $auction?->leading_hold_id !== null
                && $auction->leading_hold_id !== $hold->id
                && in_array($hold->state, ['refund_pending', 'released', 'attention'], true);
            $submittedAt = $bid?->created_at ?? $hold->created_at;
            $statusAt = $bid?->updated_at?->isAfter($hold->updated_at) ? $bid->updated_at : $hold->updated_at;
        @endphp
        <article wire:key="house-bid-{{ $hold->id }}" data-scroll-item class="flex flex-wrap items-center justify-between gap-3 border-t border-laac-border pt-3 text-sm">
            <div class="min-w-0">
                @if ($auction)
                    <a class="font-semibold wrap-anywhere text-laac-accent-text hover:text-laac-accent-heading"
                        href="{{ public_route('houses.show', ['houseId' => $auction->house_id]) }}">{{ $auction->house->name }}</a>
                @endif
                <p class="mt-1 text-laac-muted">{{ $hold->character?->name ?? __('Unavailable') }}</p>
            </div>
            <div class="min-w-0 text-right">
                <p class="text-xs text-laac-muted">{{ $unconfirmedAmount || $outbid ? __('Bid amount') : __('Confirmed bid') }}</p>
                <p class="font-semibold tabular-nums">{{ number_format($unconfirmedAmount ? ($bid?->amount ?? $hold->amount) : $hold->amount) }} {{ __('gold') }}</p>
                @if ($outbid)
                    <p class="mt-1 font-semibold text-laac-accent-text">{{ __('Your bid was outbid.') }}</p>
                @endif
                <p @class([
                    'mt-1',
                    'text-laac-info-text' => $hold->state === 'reserving',
                    'text-laac-success-text' => in_array($hold->state, ['leading', 'captured', 'released'], true),
                    'text-laac-danger-marker' => $hold->state === 'rejected',
                    'text-laac-muted' => ! in_array($hold->state, ['reserving', 'leading', 'captured', 'released', 'rejected'], true),
                ])>{{ __(\App\Application\GameHouse\Auctions\HouseAuctionLabels::hold($hold->state)) }}</p>
            </div>
            @if ($bid?->state === 'rejected')
                <div class="w-full space-y-1 text-sm text-laac-danger-marker" role="status">
                    @if ($hold->state !== 'rejected')
                        <p>{{ __('Last bid declined') }}: {{ number_format($bid->amount) }} {{ __('gold') }}</p>
                    @endif
                    <p>{{ __(\App\Application\GameHouse\Auctions\HouseAuctionLabels::failure($bid->result_code)) }}</p>
                    @if ($hold->state === 'rejected')
                        <p class="text-laac-muted">{{ __('No funds were reserved.') }}</p>
                    @endif
                </div>
            @endif
            <div class="flex w-full flex-wrap justify-between gap-x-4 gap-y-1 text-xs text-laac-dim">
                @if ($submittedAt)
                    <p>{{ __('Bid placed (UTC)') }}:
                        <time datetime="{{ $submittedAt->toIso8601String() }}">{{ $submittedAt->utc()->format('Y-m-d H:i') }}</time>
                    </p>
                @endif
                @if ($statusAt)
                    <p>{{ __('Status updated (UTC)') }}:
                        <time datetime="{{ $statusAt->toIso8601String() }}">{{ $statusAt->utc()->format('Y-m-d H:i') }}</time>
                    </p>
                @endif
            </div>
        </article>
    @empty
        <p class="text-sm text-laac-muted">{{ __('You have no house bids.') }}</p>
    @endforelse
    </div>
    </div>
</section>
