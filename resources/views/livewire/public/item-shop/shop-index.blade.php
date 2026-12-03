<div class="space-y-5">
    @if ($balance !== null)
        <x-public.shop-balance :balance="$balance" :currency="$currencyName" />
    @endif
    <ul class="grid gap-3 md:grid-cols-2">
        @forelse ($products as $product)
            <li wire:key="shop-product-{{ $product->id }}" class="laac-panel flex flex-col gap-3 p-4">
                <div class="flex items-start gap-3">
                    <x-public.shop-sprite :definition="$product->definition" :large="!$product->type->isParcel()" />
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
                        @else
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
        :price="$reviewed ? $catalog->getPrice($reviewed) : 0" :quantity="$quantity" :open="$confirmationOpen" />
</div>
