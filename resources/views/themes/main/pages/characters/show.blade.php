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
    >
        @if ($ownedHouses->isNotEmpty())
            <x-slot:house>
                @foreach ($ownedHouses as $ownedHouse)
                    <a class="block text-amber-200 hover:text-amber-100" href="{{ public_route('houses.show', ['houseId' => $ownedHouse->id]) }}">{{ $ownedHouse->name }}</a>
                @endforeach
            </x-slot:house>
        @endif
    </x-character.profile>
</article>
