<section class="min-w-0 space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Game account'), 'title' => __('Delete character'), 'description' => null,
    ])
    <livewire:public.account.delete-character-form :character-id="$characterId" />
</section>
