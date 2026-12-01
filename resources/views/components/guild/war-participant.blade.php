@props(['agreement', 'side'])

@php($url = app(\App\Application\GameGuild\War\ReadGuildWarAgreements::class)->participantUrl($agreement, $side))
@if ($url !== null)
    <a href="{{ $url }}" {{ $attributes->class(['no-underline hover:text-laac-accent-heading']) }}>
        {{ $agreement->identities[$side]['name'] }}
    </a>
@else
    <span {{ $attributes }}>{{ $agreement->identities[$side]['name'] }}</span>
@endif
