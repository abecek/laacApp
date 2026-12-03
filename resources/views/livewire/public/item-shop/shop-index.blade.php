@use(App\Application\ItemShop\Payments\PointPaymentGateways)
@use(App\Application\ItemShop\ViewModels\ShopCurrencyLabel)
@use(Illuminate\Support\Str)

@php($currencyName = app(ShopCurrencyLabel::class)->getName())

<div class="space-y-5">
    @unless ($confirmationOpen)
        @if ($purchaseNotice !== null || $errors->has('checkout'))
            <p class="laac-feedback laac-state-danger p-4 text-sm" role="alert">
                {{ $errors->first('checkout') ?: $purchaseNotice }}
            </p>
        @endif
    @endunless
    @if ($balance !== null)
        <x-public.shop-balance :balance="$balance" :currency="$currencyName" />
    @elseif (app(PointPaymentGateways::class)->isCheckoutAvailable(auth()->user()?->country_code))
        <div class="flex justify-end">
            <a class="laac-button" href="{{ public_route('shop.points') }}">
                {{ __('Buy :currency', ['currency' => Str::ucfirst($currencyName)]) }}
            </a>
        </div>
    @endif
    @if ($isGameUnavailable)
        <section class="laac-feedback laac-state-warning p-4 text-sm" role="status">
            <p>{{ __('Sorry, the game server is currently unavailable. You can buy shop products once it is back online.') }}</p>
        </section>
    @endif
    <ul class="grid gap-3 md:grid-cols-2">
        @forelse ($products as $product)
            <li wire:key="shop-product-{{ $product->id }}" class="laac-panel flex flex-col gap-3 p-4">
                <div class="flex items-start gap-3">
                    <x-public.shop-sprite :product="$product" :large="!$product->type->isParcel()" />
                    <div class="min-w-0">
                        <h2 class="wrap-anywhere text-lg font-semibold text-laac-heading">{{ $product->name }}</h2>
                        <p class="text-sm text-laac-muted">{{ __($product->type->getLabel()) }}</p>
                    </div>
                </div>
                @if (filled($product->description))
                    <p class="whitespace-pre-line text-sm">{{ $product->description }}</p>
                @endif
                @if ($product->type->isParcel())
                    <ul class="flex flex-wrap gap-3 text-sm text-laac-muted">
                        @foreach ($product->definition['items'] ?? [] as $item)
                            <li class="flex items-center gap-1">
                                <x-public.shop-sprite :definition="$item" />
                                {{ $item['count'] }} × {{ $item['name'] }}
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div class="mt-auto">
                    <div class="flex items-center justify-between gap-2">
                        <p class="min-w-0 wrap-anywhere font-semibold">
                            @if ($catalog->isPromotionActive($product))
                                <del class="mr-1 text-sm text-laac-muted">{{ number_format($product->price) }}</del>
                            @endif
                            {{ number_format($catalog->getPrice($product)) }} {{ $currencyName }}
                        </p>
                        @if (!$availability->isSaleable($product, $operations))
                            <span class="text-right text-sm text-laac-muted">
                                {{ $product->state === 'paused' ? __('Sales paused') : __('Currently unavailable') }}
                            </span>
                        @elseif ($canPurchase)
                            <button class="laac-button shrink-0" type="button" wire:click="review({{ $product->id }})">
                                {{ __('Buy') }}
                            </button>
                        @elseif (!auth()->check())
                            <a class="laac-button shrink-0"
                                href="{{ public_route('shop.index', ['offer' => $product->sku]) }}">
                                {{ __('Buy') }}
                            </a>
                        @elseif ($purchaseNotice === null)
                            <span class="text-right text-sm text-laac-muted">
                                {{ __('Verify your account to purchase.') }}
                            </span>
                        @endif
                    </div>
                    @if ($catalog->isPromotionActive($product) && filled($product->promotion_description))
                        <p class="mt-2 wrap-anywhere text-sm text-laac-accent">{{ $product->promotion_description }}</p>
                    @endif
                </div>
            </li>
        @empty
            <li class="laac-panel col-span-full p-4">{{ __('No shop offers are available.') }}</li>
        @endforelse
    </ul>
    {{ $products->links() }}
    <x-public.shop-confirmation :product="$reviewed" :characters="$characters" :currency="$currencyName"
        :price="$reviewed ? $catalog->getPrice($reviewed) : 0" :quantity="$quantity" :open="$confirmationOpen"
        :preview-sex="$previewSex" :delivery-town="$deliveryTown" :use-character-town="$useCharacterTown"
        :character-selected="$character !== null" :recipient-issue="$recipientIssue" />
</div>
