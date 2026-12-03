@use(App\Application\ItemShop\Payments\PointPaymentGateways)
@use(App\Application\ItemShop\ShopPurchaseAccess)
@use(App\Models\User)
@use(Illuminate\Support\Str)

@props(['balance', 'currency', 'historyLink' => true])

@php($buyer = auth()->user())
@php($pointCheckout = $buyer instanceof User && app(ShopPurchaseAccess::class)->canBuy($buyer)
    && app(PointPaymentGateways::class)->isCheckoutAvailable($buyer->country_code))
@php($currencyLabel = Str::ucfirst($currency))

<section class="laac-panel flex flex-wrap items-center justify-between gap-4 p-4" aria-label="{{ __('Purchases') }}">
    <div>
        <h2 class="laac-section-label">{{ __('Available shop balance') }}</h2>
        <p class="text-2xl font-bold text-laac-heading tabular-nums">
            {{ number_format($balance['available']) }} {{ $currency }}
        </p>
        @if ($balance['reserved'] > 0)
            <p class="text-sm text-laac-muted">
                {{ __('Reserved for orders: :points', ['points' => number_format($balance['reserved'])]) }}
            </p>
        @endif
    </div>
    @if ($historyLink)
        <div class="flex flex-wrap items-center gap-2">
            @if ($pointCheckout)
                <a class="laac-button" href="{{ public_route('shop.points') }}">
                    {{ __('Buy :currency', ['currency' => $currencyLabel]) }}
                </a>
            @endif
            <a class="laac-button laac-button--secondary" href="{{ public_route('account.point-purchases') }}">
                {{ __(':currency purchases', ['currency' => $currencyLabel]) }}
            </a>
            <a class="laac-button laac-button--secondary" href="{{ public_route('account.purchases') }}">
                {{ __('Shopping history') }}
            </a>
        </div>
    @endif
</section>
