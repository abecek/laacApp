<section class="min-w-0 space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Community'), 'title' => __('Guild'), 'description' => null,
    ])
    <livewire:public.game-guild.guild-profile :guild-id="$guild->id" />
    <div class="flex flex-wrap items-center justify-between gap-3" data-guild-profile-actions>
        @include(public_theme_view('partials.content.back-link'), ['url' => $backUrl, 'wrapperClass' => 'm-0'])
        @auth
            @if (auth()->user()->hasVerifiedEmail() && auth()->user()->status->value === 'active'
                && $guild->name_hold_operation_id === null && config('game-guilds.management_enabled') && $guild->recruitment_mode === 'open')
                <div class="ml-auto">
                    <livewire:public.game-guild.guild-application-form :guild-id="$guild->id" />
                </div>
            @endif
        @endauth
    </div>
</section>
