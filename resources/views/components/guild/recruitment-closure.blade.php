@props(['request'])

@if ($request->state === 'superseded')
    <p class="text-sm wrap-anywhere text-laac-accent-text">
        @if ($request->superseded_reason === 'joined_guild' && $request->superseded_guild_name !== null
            && config('game-guilds.enabled') && $request->supersedingGuild !== null)
            @php($messageParts = explode(':guild', __('The character has joined :guild.'), 2))
            {{ $messageParts[0] }}<a
                class="font-semibold text-laac-accent-text hover:text-laac-accent-heading"
                href="{{ public_route('guilds.show', ['guildId' => $request->supersedingGuild->id]) }}"
            >{{ $request->superseded_guild_name }}</a>{{ $messageParts[1] ?? '' }}
        @else
            {{ app(\App\Application\GameGuild\ViewModels\GuildRecruitmentClosureMessages::class)->forRequest($request) }}
        @endif
    </p>
@endif
