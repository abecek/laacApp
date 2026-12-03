@props(['definition', 'large' => false])

@php($image = app(\App\Application\ItemShop\ShopImages::class)->getUrl($definition))
@if ($image)
    <img src="{{ $image }}" alt="" @class(['laac-shop-sprite', 'size-16' => $large, 'size-8' => ! $large])
        loading="lazy" decoding="async">
@endif
