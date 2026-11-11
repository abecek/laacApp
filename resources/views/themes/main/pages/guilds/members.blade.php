<section class="min-w-0 space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('Guild'), 'title' => __('Members'), 'description' => null,
    ])
    <livewire:public.game-guild.guild-members :guild-id="$guild->id" />
    @include('themes.main.partials.content.back-link', [
        'url' => public_route('guilds.show', ['guildId' => $guild->id]),
    ])
</section>
