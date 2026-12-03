<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => $sidebarSectionLabel, 'title' => __('Item Shop'), 'description' => null,
    ])
    <livewire:public.item-shop.shop-index :initial-offer="$initialOffer" />
</section>
