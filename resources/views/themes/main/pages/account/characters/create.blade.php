<section class="min-w-0 space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('Game account'), 'title' => __('Create character'), 'description' => null,
    ])
    <livewire:public.account.create-character-form />
</section>
