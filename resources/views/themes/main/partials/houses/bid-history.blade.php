<section id="house-bid-history" class="laac-panel laac-panel--inset mt-5 min-w-0 space-y-3 sm:p-5">
    <h2 class="font-semibold text-laac-accent-text">{{ __('My bids in this auction') }}</h2>
    <p class="text-xs text-laac-muted">{{ __('Only your bids in the current auction are shown, including bid increases.') }}</p>
    @if ($bidHistory->isNotEmpty())
        <div class="theme-scrollbar min-w-0 overflow-x-auto focus-visible:outline-2 focus-visible:outline-laac-accent"
            tabindex="0" role="region" aria-label="{{ __('My bids in this auction') }}">
            <table class="laac-table w-full text-left text-sm text-laac-body">
                <thead class="border-b border-laac-border text-xs">
                    <tr>
                        <th scope="col">{{ __('Bid placed (UTC)') }}</th>
                        <th scope="col">{{ __('Character') }}</th>
                        <th scope="col" class="text-right">{{ __('Bid amount') }}</th>
                        <th scope="col">{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-laac-border-soft">
                    @foreach ($bidHistory as $attempt)
                        @php($statusLabel = \App\Application\GameHouse\Auctions\HouseAuctionLabels::bidAttempt($attempt, $auction))
                        <tr wire:key="house-bid-attempt-{{ $attempt->id }}" class="even:bg-laac-surface/40">
                            <td class="whitespace-nowrap text-xs text-laac-muted">
                                @if ($attempt->created_at)
                                    <time datetime="{{ $attempt->created_at->toIso8601String() }}">{{ $attempt->created_at->utc()->format('Y-m-d H:i') }}</time>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="font-semibold wrap-anywhere text-laac-strong">{{ $attempt->hold?->character?->name ?? __('Unavailable') }}</td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ number_format($attempt->amount) }} {{ __('gold') }}</td>
                            <td class="min-w-48">
                                <span @class([
                                    'text-laac-danger-marker' => $attempt->state === 'rejected',
                                    'text-laac-success-text' => in_array($statusLabel, ['Leading bid', 'Bid accepted'], true),
                                    'text-laac-muted' => $statusLabel === 'Replaced by your higher bid',
                                    'text-laac-accent-text' => $statusLabel === 'Your bid was outbid.'
                                        || ! in_array($attempt->state, ['rejected', 'applied', 'pending'], true),
                                    'text-laac-info-text' => $attempt->state === 'pending',
                                ])>
                                    {{ __($statusLabel) }}
                                </span>
                                @if ($attempt->state === 'rejected')
                                    <p class="mt-1 text-xs text-laac-muted">{{ __(\App\Application\GameHouse\Auctions\HouseAuctionLabels::failure($attempt->result_code)) }}</p>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $bidHistory->onEachSide(1)->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#house-bid-history']) }}
    @else
        <p class="text-sm text-laac-muted">{{ __('You have not submitted a bid in this auction.') }}</p>
    @endif
</section>
