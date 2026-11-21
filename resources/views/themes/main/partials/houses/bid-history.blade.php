<section id="house-bid-history" class="mt-5 min-w-0 space-y-3 rounded-lg border border-stone-700 bg-stone-950/40 p-4 sm:p-5">
    <h2 class="font-semibold text-amber-200">{{ __('My bids in this auction') }}</h2>
    <p class="text-xs text-stone-400">{{ __('Only your bids in the current auction are shown, including bid increases.') }}</p>
    @if ($bidHistory->isNotEmpty())
        <div class="theme-scrollbar min-w-0 overflow-x-auto focus-visible:outline-2 focus-visible:outline-amber-300"
            tabindex="0" role="region" aria-label="{{ __('My bids in this auction') }}">
            <table class="w-full text-left text-sm text-stone-300">
                <thead class="border-b border-stone-700 text-xs text-stone-400">
                    <tr>
                        <th scope="col" class="px-3 py-2">{{ __('Bid placed (UTC)') }}</th>
                        <th scope="col" class="px-3 py-2">{{ __('Character') }}</th>
                        <th scope="col" class="px-3 py-2 text-right">{{ __('Bid amount') }}</th>
                        <th scope="col" class="px-3 py-2">{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-800">
                    @foreach ($bidHistory as $attempt)
                        @php($statusLabel = \App\Application\GameHouse\Auctions\HouseAuctionLabels::bidAttempt($attempt, $auction))
                        <tr wire:key="house-bid-attempt-{{ $attempt->id }}" class="even:bg-stone-900/40">
                            <td class="px-3 py-3 whitespace-nowrap text-xs text-stone-400">
                                @if ($attempt->created_at)
                                    <time datetime="{{ $attempt->created_at->toIso8601String() }}">{{ $attempt->created_at->utc()->format('Y-m-d H:i') }}</time>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-3 py-3 font-semibold wrap-anywhere text-stone-200">{{ $attempt->hold?->character?->name ?? __('Unavailable') }}</td>
                            <td class="px-3 py-3 text-right whitespace-nowrap tabular-nums">{{ number_format($attempt->amount) }} {{ __('gold') }}</td>
                            <td class="min-w-48 px-3 py-3">
                                <span @class([
                                    'text-red-300' => $attempt->state === 'rejected',
                                    'text-emerald-200' => in_array($statusLabel, ['Leading bid', 'Bid accepted'], true),
                                    'text-stone-400' => $statusLabel === 'Replaced by your higher bid',
                                    'text-amber-200' => $statusLabel === 'Your bid was outbid.'
                                        || ! in_array($attempt->state, ['rejected', 'applied', 'pending'], true),
                                    'text-sky-200' => $attempt->state === 'pending',
                                ])>
                                    {{ __($statusLabel) }}
                                </span>
                                @if ($attempt->state === 'rejected')
                                    <p class="mt-1 text-xs text-stone-400">{{ __(\App\Application\GameHouse\Auctions\HouseAuctionLabels::failure($attempt->result_code)) }}</p>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $bidHistory->onEachSide(1)->links('themes.main.pagination.livewire', ['scrollTo' => '#house-bid-history']) }}
    @else
        <p class="text-sm text-stone-400">{{ __('You have not submitted a bid in this auction.') }}</p>
    @endif
</section>
