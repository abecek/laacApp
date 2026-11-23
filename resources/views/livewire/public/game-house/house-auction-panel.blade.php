<div id="house-sale-actions" wire:poll.5s="refreshStatus">
    @if ($configurationError)
        <x-forms.status-message type="warning">
            {{ __('House bidding is temporarily unavailable. Please contact support.') }}
        </x-forms.status-message>
    @endif
    @if ($terms !== null)
        <section class="space-y-4 rounded-lg border border-stone-700 bg-stone-950/40 p-4 sm:p-5">
            <h2 class="font-semibold text-amber-200">
                {{ $auction?->market === 'resale' ? __('Player house sale') : __('House auction') }}
            </h2>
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
                <form wire:submit="submit({{ $auction?->id ?? 'null' }}, {{ $auction?->listing_revision ?? 0 }})"
                    novalidate class="space-y-3 border-t border-stone-700 pt-4">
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
                    @foreach (['characterId', 'amount'] as $field)
                        @error($field)<p role="alert" class="text-sm text-red-300">{{ $message }}</p>@enderror
                    @endforeach
                    <div class="flex items-center gap-3">
                        <x-forms.primary-button type="submit" wire:loading.attr="disabled" wire:target="submit">
                            {{ __('Place bid') }}
                        </x-forms.primary-button>
                        @if ($canBuyNow)
                            <x-forms.primary-button type="button" wire:click="openSaleAction('buy')">
                                {{ __('Buy Now') }} · {{ number_format($auction->buy_now_price) }} {{ __('gold') }}
                            </x-forms.primary-button>
                        @endif
                    </div>
                </form>
            @endif
        </section>
    @endif
    @error('bid')
        <x-forms.status-message type="error" :class="$terms !== null ? 'mt-6' : ''">
            {{ $message }}
        </x-forms.status-message>
    @enderror
    @if ($feedback)
        <x-forms.status-message :type="$feedbackType" :class="($terms !== null || $configurationError) ? 'mt-6' : ''">
            {{ __($feedback) }}
        </x-forms.status-message>
    @endif
    @if ($writeEnabled)
    <dialog wire:ignore.self x-effect="$wire.saleDialog !== null ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
        x-on:cancel.prevent="$wire.closeSaleAction()" aria-labelledby="house-sale-heading"
        class="fixed inset-0 m-auto h-fit max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-[470px] overflow-y-auto rounded-lg
            border border-stone-700 bg-stone-900 p-5 text-stone-100 backdrop:bg-black/70 sm:p-6">
        @if ($saleDialog !== null)
            <form wire:submit="confirmSaleAction" autocomplete="off" novalidate
                class="flex min-h-64 flex-col justify-between gap-4">
                <h2 id="house-sale-heading" class="text-lg font-semibold text-amber-200">
                    {{ __($saleDialog['action'] === 'buy' ? 'Confirm Buy Now' : ($saleDialog['action'] === 'cancel' ? 'Cancel house sale' : 'List house for sale')) }}
                </h2>
                @if ($saleDialog['action'] === 'list')
                    <p class="text-sm text-stone-300">
                        {{ __('A completed sale moves eligible items to the seller’s depot and clears house access lists.') }}
                    </p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block space-y-1 text-sm">{{ __('Starting price') }}
                            <input type="text" name="minimum_price" wire:model="minimumPrice" autocomplete="off"
                                inputmode="numeric" maxlength="19"
                                class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3">
                        </label>
                        <label class="block space-y-1 text-sm">{{ __('Buy Now price (optional)') }}
                            <input type="text" name="buy_now_price" wire:model="buyNowPrice" autocomplete="off"
                                inputmode="numeric" maxlength="19"
                                class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3">
                        </label>
                    </div>
                @elseif ($saleDialog['action'] === 'buy')
                    <p class="text-sm text-stone-300">{{ __('Buy Now') }} · {{ number_format((int) $saleDialog['buyNowPrice']) }} {{ __('gold') }}</p>
                    <label class="block space-y-1 text-sm">{{ __('Character') }}
                        <select wire:model="characterId" class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3">
                            <option value="">{{ __('Select a character') }}</option>
                            @foreach ($characters as $character)<option value="{{ $character->id }}">{{ $character->name }}</option>@endforeach
                        </select>
                    </label>
                @endif
                <label class="block space-y-1 text-sm">{{ __('Current password') }}
                    <input type="password" wire:model="password" autocomplete="new-password"
                        class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3">
                </label>
                @if (auth()->user()?->hasPublicTwoFactorAuthentication())
                    <label class="block space-y-1 text-sm">{{ __('Two-factor code') }}
                        <input wire:model="code" inputmode="numeric" autocomplete="one-time-code"
                            class="block min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3">
                    </label>
                @endif
                <label class="flex items-start gap-3 text-sm text-stone-300">
                    <input type="checkbox" wire:model="confirmed" class="mt-1 size-5 shrink-0">
                    <span>{{ __('I confirm this action.') }}</span>
                </label>
                @foreach (['characterId', 'confirmed', 'password', 'code'] as $field)
                    @error($field)<p role="alert" class="text-sm text-red-300">{{ $message }}</p>@enderror
                @endforeach
                @if ($saleFailure !== null)
                    <x-forms.status-message type="error">{{ $saleFailure }}</x-forms.status-message>
                @endif
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" wire:click="closeSaleAction"
                        class="min-h-11 px-3 text-sm font-medium text-amber-300 transition hover:text-amber-200">
                        {{ __('Back') }}
                    </button>
                    <x-forms.primary-button type="submit" wire:loading.attr="disabled" wire:target="confirmSaleAction">
                        {{ __('Confirm') }}
                    </x-forms.primary-button>
                </div>
            </form>
        @endif
    </dialog>
    @endif
    @if ($bidHistory !== null)
        @include('themes.main.partials.houses.bid-history')
    @endif
    @if ($backUrl !== null || $canManageSale)
        <div class="flex flex-wrap items-center justify-between gap-3 pt-4">
            @if ($backUrl !== null)
                @include('themes.main.partials.content.back-link', ['url' => $backUrl, 'wrapperClass' => 'm-0'])
            @endif
            @if ($canManageSale)
                <div class="ml-auto flex flex-wrap justify-end gap-3">
                    @if ($saleListingAvailableAt !== null)
                        <div x-data="{ showLimit: false }" class="relative max-w-full cursor-not-allowed rounded"
                            tabindex="0" role="group" aria-label="{{ __('List house for sale') }}"
                            aria-describedby="house-sale-listing-limit"
                            x-on:mouseenter="showLimit = true" x-on:mouseleave="showLimit = false"
                            x-on:focusin="showLimit = true" x-on:focusout="showLimit = false"
                            x-on:click="showLimit = true" x-on:click.outside="showLimit = false"
                            x-on:keydown.escape="showLimit = false">
                            <x-forms.primary-button type="button" disabled aria-disabled="true"
                                class="pointer-events-none">
                                {{ __('List house for sale') }}
                            </x-forms.primary-button>
                            <span id="house-sale-listing-limit" role="tooltip" x-cloak x-show="showLimit"
                                class="absolute right-0 bottom-full z-20 w-72 max-w-[calc(100vw-3rem)]
                                    rounded-lg border border-amber-700/60 bg-stone-950 px-3 py-2 text-sm
                                    leading-6 text-amber-100 shadow-lg shadow-black/40">
                                {{ __('Listing limit reached. You can list another house at :time (UTC).', [
                                    'time' => $saleListingAvailableAt->utc()->format('Y-m-d H:i:s'),
                                ]) }}
                            </span>
                        </div>
                    @else
                        <x-forms.primary-button type="button" wire:click="openSaleAction('list')">
                            {{ $auction?->active_house_id === null ? __('List house for sale') : __('Edit house sale') }}
                        </x-forms.primary-button>
                    @endif
                    @if ($auction?->active_house_id !== null)
                        <button type="button" wire:click="openSaleAction('cancel')"
                            class="min-h-11 rounded border border-stone-600 px-4 text-sm text-stone-200 hover:bg-stone-800">
                            {{ __('Cancel house sale') }}
                        </button>
                    @endif
                </div>
            @endif
        </div>
    @endif
</div>
