<section class="min-w-0 space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Community'), 'title' => __('Guild wars'), 'description' => null,
    ])
    <livewire:public.game-guild.guild-war-list />
</section>
