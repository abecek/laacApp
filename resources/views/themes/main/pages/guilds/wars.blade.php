<section class="min-w-0 space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('Community'), 'title' => __('Guild wars'), 'description' => null,
    ])
    <livewire:public.game-guild.guild-war-list />
    <livewire:public.game-guild.guild-war-diplomacy />
</section>
