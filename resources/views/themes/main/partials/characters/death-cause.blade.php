@use('App\Application\GameCharacter\Data\PublicDeathCause')

@php
    $causeLabel = match ($death->cause) {
        PublicDeathCause::Player => __('Player'),
        PublicDeathCause::Monster => __('Monster'),
        PublicDeathCause::Environment => __('Environment'),
        PublicDeathCause::Unknown => __('Unknown cause'),
    };
@endphp

<div class="flex min-w-0 flex-wrap items-center justify-start gap-2 text-left wrap-anywhere">
    <span @class([
        'laac-badge',
        'laac-death-cause--player' => $death->cause === PublicDeathCause::Player,
        'laac-death-cause--monster' => $death->cause === PublicDeathCause::Monster,
        'laac-death-cause--environment' => $death->cause === PublicDeathCause::Environment,
    ])>{{ $causeLabel }}</span>

    @if ($death->cause === PublicDeathCause::Player && $death->killerName !== null)
        <a
            class="underline decoration-laac-dim underline-offset-2 hover:text-laac-accent"
            href="{{ public_route('characters.show', ['characterName' => $death->killerName]) }}"
        >{{ $death->killerName }}</a>
    @elseif ($death->cause === PublicDeathCause::Monster)
        <span>{{ $death->killerName }}</span>
    @elseif ($death->cause === PublicDeathCause::Environment)
        <span>{{ __('Field effect') }}</span>
    @endif
</div>
