<section class="min-w-0 space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('Community'), 'title' => __('Create guild'), 'description' => null,
    ])
    <livewire:public.game-guild.create-guild-form />
</section>
