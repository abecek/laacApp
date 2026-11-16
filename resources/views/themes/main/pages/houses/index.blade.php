<section class="min-w-0 space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('World'), 'title' => __('Houses'), 'description' => null,
    ])
    <livewire:public.game-house.house-catalog />
</section>
