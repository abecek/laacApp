<article class="@container min-w-0 space-y-5">
    @include('themes.main.partials.content.back-link', [
        'url' => $backUrl,
        'label' => __('Back to character search'),
    ])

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
