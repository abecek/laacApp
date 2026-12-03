@use(App\Application\ItemShop\ShopImages)

@props(['definition' => [], 'large' => false, 'product' => null, 'sex' => null])

@php
    $images = app(ShopImages::class);
    $previews = $product === null
        ? array_filter(['shared' => $images->getUrl($definition)])
        : $images->getProductPreviews($product, $sex);
@endphp

@if ($previews !== [])
    <span class="flex shrink-0 items-start gap-2">
        @foreach ($previews as $variant => $image)
            <span class="flex flex-col items-center gap-1">
                <img src="{{ $image }}" alt="" @class(['laac-shop-sprite', 'size-16' => $large, 'size-8' => ! $large])
                    loading="lazy" decoding="async">
                @if ($variant !== 'shared')
                    <span class="text-xs text-laac-muted">{{ $variant === 'female' ? __('Female') : __('Male') }}</span>
                @endif
            </span>
        @endforeach
    </span>
@endif
