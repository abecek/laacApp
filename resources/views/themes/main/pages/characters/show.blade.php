<article class="@container min-w-0 space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        @include('themes.main.partials.content.back-link', [
            'url' => $backUrl,
            'label' => __('Back to character search'),
            'wrapperClass' => '',
        ])
        @auth
            <livewire:public.game-guild.guild-invitation-form :modal="true" :target-character-name="$character->name"
                :key="'profile-guild-invitation-'.$character->name" />
        @endauth
    </div>

    <x-character.profile
        :$character
        :$vocationLabel
        :$sexLabel
        :$lastLoginLabel
        :$experienceLabel
        :$profileSections
        :game-account-banned="$character->gameAccountBanned"
    />
</article>
