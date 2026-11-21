<div wire:poll.5s="refreshStatus">
    @if ($configurationError)
        <x-forms.status-message type="warning">
            {{ __('House bidding is temporarily unavailable. Please contact support.') }}
        </x-forms.status-message>
    @endif
    @if ($terms !== null)
        <section class="space-y-4 rounded-lg border border-stone-700 bg-stone-950/40 p-4 sm:p-5">
            <h2 class="font-semibold text-amber-200">{{ __('House auction') }}</h2>
            <dl class="grid grid-cols-2 gap-4 text-sm">
                <div><dt class="text-stone-400">{{ __('Current bid') }}</dt>
                    <dd class="mt-1 font-semibold tabular-nums">{{ $leading ? number_format($leading->amount).' '.__('gold') : '—' }}</dd></div>
                <div><dt class="text-stone-400">{{ __('Minimum bid') }}</dt>
                    <dd class="mt-1 font-semibold tabular-nums">{{ $minimum === null ? '—' : number_format($minimum).' '.__('gold') }}</dd></div>
                <div><dt class="text-stone-400">{{ __('Auction ends (UTC)') }}</dt>
                    <dd class="mt-1">{{ $auction?->ends_at?->utc()->format('Y-m-d H:i') ?? __('After the first accepted bid') }}</dd></div>
                <div><dt class="text-stone-400">{{ __('Requirements') }}</dt>
                    <dd class="mt-1">{{ __('Level :level', ['level' => $terms['minimumLevel']]) }}
                        @if ($terms['premiumRequired']) · {{ __('Premium required') }} @endif</dd></div>
            </dl>
            @if ($auction !== null)
                <p role="status" class="text-sm text-amber-200">{{ __(\App\Application\GameHouse\Auctions\HouseAuctionLabels::state($auction->state)) }}</p>
            @endif
            @if ($canBid)
                <form wire:submit="submit" novalidate class="space-y-3 border-t border-stone-700 pt-4">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="space-y-1 text-sm text-stone-300"><span>{{ __('Character') }}</span>
                            <select wire:model="characterId" class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3">
                                <option value="">{{ __('Select a character') }}</option>
                                @foreach ($characters as $character)<option value="{{ $character->id }}">{{ $character->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="space-y-1 text-sm text-stone-300"><span>{{ __('Your bid (gold)') }}</span>
                            <input wire:model="amount" inputmode="numeric" maxlength="19"
                                class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3">
                        </label>
                    </div>
                    <p class="text-xs text-stone-400">{{ __('Your bid is reserved from this character’s bank until outbid or settlement.') }}</p>
                    @foreach (['characterId', 'amount', 'bid'] as $field)
                        @error($field)<p role="alert" class="text-sm text-red-300">{{ $message }}</p>@enderror
                    @endforeach
                    <x-forms.primary-button type="submit" wire:loading.attr="disabled" wire:target="submit">
                        {{ __('Place bid') }}
                    </x-forms.primary-button>
                </form>
            @endif
            @if ($feedback)
                <x-forms.status-message :type="$feedbackType">{{ __($feedback) }}</x-forms.status-message>
            @endif
        </section>
    @endif
    @if ($bidHistory !== null)
        @include('themes.main.partials.houses.bid-history')
    @endif
</div>
