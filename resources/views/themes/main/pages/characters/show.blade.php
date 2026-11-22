<article class="@container min-w-0 space-y-5">
    @auth
        <div class="flex justify-end">
            <livewire:public.game-guild.guild-invitation-form :modal="true" :target-character-name="$character->name"
                :key="'profile-guild-invitation-'.$character->name" />
        </div>
    @endauth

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
    @include('themes.main.partials.content.back-link', ['url' => $backUrl, 'wrapperClass' => 'm-0'])
</article>
