<div id="house-sale-actions" wire:poll.5s="refreshStatus">
    @if ($configurationError)
        <x-forms.status-message type="warning">
            {{ __('House bidding is temporarily unavailable. Please contact support.') }}
        </x-forms.status-message>
    @endif
    @if ($terms !== null)
        <section class="laac-panel laac-panel--inset space-y-4 sm:p-5">
            <h2 class="font-semibold text-laac-accent-text">
                {{ $auction?->market === 'resale' ? __('Player house sale') : __('House auction') }}
            </h2>
            <dl class="grid grid-cols-2 gap-4 text-sm">
                <div><dt class="text-laac-muted">{{ __('Current bid') }}</dt>
                    <dd class="mt-1 font-semibold tabular-nums">{{ $leading ? number_format($leading->amount).' '.__('gold') : '—' }}</dd></div>
                <div><dt class="text-laac-muted">{{ __('Minimum bid') }}</dt>
                    <dd class="mt-1 font-semibold tabular-nums">{{ $minimum === null ? '—' : number_format($minimum).' '.__('gold') }}</dd></div>
                <div><dt class="text-laac-muted">{{ __('Auction ends (UTC)') }}</dt>
                    <dd class="mt-1">{{ $auction?->ends_at?->utc()->format('Y-m-d H:i') ?? ($auction?->market === 'resale' ? '—' : __('After the first accepted bid')) }}</dd></div>
                <div><dt class="text-laac-muted">{{ __('Requirements') }}</dt>
                    <dd class="mt-1">{{ __('Level :level', ['level' => $terms['minimumLevel']]) }}
                        @if ($terms['premiumRequired']) · {{ __('Premium required') }} @endif</dd></div>
            </dl>
            @if ($auction !== null)
                @if ($auction->listing_fee !== null && $auction->published_at === null)
                    <p class="text-sm text-laac-body">
                        {{ __('Listing fee: :amount gold', ['amount' => number_format($auction->listing_fee['amount'])]) }}
                    </p>
                @endif
                <p role="status" class="text-sm text-laac-accent-text">{{ __(\App\Application\GameHouse\Auctions\HouseAuctionLabels::state($auction->state)) }}</p>
            @endif
            @if ($canBid)
                <form wire:submit="submit({{ $auction?->id ?? 'null' }}, {{ $auction?->listing_revision ?? 0 }})"
                    novalidate class="space-y-3 border-t border-laac-border pt-4">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="space-y-1 text-sm text-laac-body"><span>{{ __('Character') }}</span>
                            <select wire:model="characterId" class="laac-field block w-full">
                                <option value="">{{ __('Select a character') }}</option>
                                @foreach ($characters as $character)<option value="{{ $character->id }}">{{ $character->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="space-y-1 text-sm text-laac-body"><span>{{ __('Your bid (gold)') }}</span>
                            <input wire:model="amount" inputmode="numeric" maxlength="19"
                                class="laac-field block w-full">
                        </label>
                    </div>
                    <p class="text-xs text-laac-muted">{{ __('Your bid is reserved from this character’s bank until outbid or settlement.') }}</p>
                    @foreach (['characterId', 'amount'] as $field)
                        @error($field)<p role="alert" class="text-sm text-laac-danger-marker">{{ $message }}</p>@enderror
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
    @if ($listingFeeFailure !== null)
        <x-forms.status-message type="error">{{ __($listingFeeFailure) }}</x-forms.status-message>
    @endif
    @if ($feedback)
        <x-forms.status-message :type="$feedbackType" :class="($terms !== null || $configurationError) ? 'mt-6' : ''">
            {{ __($feedback) }}
        </x-forms.status-message>
    @endif
    @if ($writeEnabled)
    <dialog wire:ignore.self x-effect="$wire.saleDialog !== null ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
        x-on:cancel.prevent="$wire.closeSaleAction()" aria-labelledby="house-sale-heading"
        class="laac-dialog laac-dialog--form h-fit max-w-[470px]">
        @if ($saleDialog !== null)
            <form wire:submit="confirmSaleAction" autocomplete="off" novalidate
                class="flex min-h-64 flex-col justify-between gap-4">
                <h2 id="house-sale-heading" class="text-lg font-semibold text-laac-accent-text">
                    {{ __($saleDialog['action'] === 'buy' ? 'Confirm Buy Now' : ($saleDialog['action'] === 'cancel' ? 'Cancel house sale' : 'List house for sale')) }}
                </h2>
                @if ($saleDialog['action'] === 'list')
                    <p class="text-sm text-laac-body">
                        {{ __('A completed sale moves eligible items to the seller’s depot and clears house access lists.') }}
                    </p>
                    @if ($saleDialog['fee'] !== null)
                        @php($fee = $saleDialog['fee'])
                        <div class="space-y-1 text-sm text-laac-body">
                            <p class="font-semibold">
                                {{ __('Listing fee: :amount gold', ['amount' => number_format($fee['amount'])]) }}
                            </p>
                            @if ($fee['mode'] === 'per_sqm')
                                <p>{{ __(':area sqm × :rate gold per sqm', [
                                    'area' => number_format($fee['area']), 'rate' => number_format($fee['rate']),
                                ]) }}</p>
                            @endif
                            <p>{{ __('The fee comes from the bank of :character.', ['character' => $seller?->name]) }}</p>
                            <p>{{ __('Once the listing is published, the fee is charged even if the house does not sell.') }}</p>
                        </div>
                    @endif
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block space-y-1 text-sm">{{ __('Starting price') }}
                            <input type="text" name="minimum_price" wire:model="minimumPrice" autocomplete="off"
                                inputmode="numeric" maxlength="19"
                                class="laac-field block w-full">
                        </label>
                        <label class="block space-y-1 text-sm">{{ __('Buy Now price (optional)') }}
                            <input type="text" name="buy_now_price" wire:model="buyNowPrice" autocomplete="off"
                                inputmode="numeric" maxlength="19"
                                class="laac-field block w-full">
                        </label>
                    </div>
                @elseif ($saleDialog['action'] === 'buy')
                    <p class="text-sm text-laac-body">{{ __('Buy Now') }} · {{ number_format((int) $saleDialog['buyNowPrice']) }} {{ __('gold') }}</p>
                    <label class="block space-y-1 text-sm">{{ __('Character') }}
                        <select wire:model="characterId" class="laac-field block w-full">
                            <option value="">{{ __('Select a character') }}</option>
                            @foreach ($characters as $character)<option value="{{ $character->id }}">{{ $character->name }}</option>@endforeach
                        </select>
                    </label>
                @endif
                <label class="block space-y-1 text-sm">{{ __('Current password') }}
                    <input type="password" wire:model="password" autocomplete="new-password"
                        class="laac-field block w-full">
                </label>
                @if (auth()->user()?->hasPublicTwoFactorAuthentication())
                    <label class="block space-y-1 text-sm">{{ __('Two-factor code') }}
                        <input wire:model="code" inputmode="numeric" autocomplete="one-time-code"
                            class="laac-field block w-full">
                    </label>
                @endif
                <label class="flex items-start gap-3 text-sm text-laac-body">
                    <input type="checkbox" wire:model="confirmed" class="mt-1 size-5 shrink-0">
                    <span>{{ __('I confirm this action.') }}</span>
                </label>
                @foreach (['characterId', 'confirmed', 'password', 'code'] as $field)
                    @error($field)<p role="alert" class="text-sm text-laac-danger-marker">{{ $message }}</p>@enderror
                @endforeach
                @if ($saleFailure !== null)
                    <x-forms.status-message type="error">{{ $saleFailure }}</x-forms.status-message>
                @endif
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" wire:click="closeSaleAction"
                        class="laac-dialog-dismiss min-h-11 px-3 text-sm font-medium transition">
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
        @include(public_theme_view('partials.houses.bid-history'))
    @endif
    @if ($backUrl !== null || $canManageSale)
        <div class="flex flex-wrap items-center justify-between gap-3 pt-4">
            @if ($backUrl !== null)
                @include(public_theme_view('partials.content.back-link'), ['url' => $backUrl, 'wrapperClass' => 'm-0'])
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
                                class="laac-tooltip absolute right-0 bottom-full z-20 w-72 max-w-[calc(100vw-3rem)] px-3 py-2 text-sm leading-6 text-laac-accent-heading">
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
                            class="min-h-11 rounded border border-laac-border-strong px-4 text-sm text-laac-strong hover:bg-laac-raised">
                            {{ __('Cancel house sale') }}
                        </button>
                    @endif
                </div>
            @endif
        </div>
    @endif
</div>
