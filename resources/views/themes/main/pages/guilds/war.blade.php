<section class="min-w-0 space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('Community'), 'title' => __('Guild war'), 'description' => null,
    ])
    <livewire:public.game-guild.guild-war-profile :war-id="$war->id" />
    @include('themes.main.partials.content.back-link', ['url' => $backUrl])
</section>
