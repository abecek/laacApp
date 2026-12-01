<section class="min-w-0 space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Community'), 'title' => __('Guild war'), 'description' => null,
    ])
    <livewire:public.game-guild.guild-war-profile :war-id="$war->id" />
    @include(public_theme_view('partials.content.back-link'), ['url' => $backUrl])
</section>
