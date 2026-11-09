@use('App\Application\GameCharacter\Data\PublicDeathCause')

@php
    $causeLabel = match ($death->cause) {
        PublicDeathCause::Player => __('Player'),
        PublicDeathCause::Monster => __('Monster'),
        PublicDeathCause::Environment => __('Environment'),
        PublicDeathCause::Unknown => __('Unknown cause'),
    };
@endphp

<div @class([
    'flex min-w-0 flex-wrap items-center gap-2 wrap-anywhere',
    'justify-end text-right' => $alignEnd ?? false,
])>
    <span @class([
        'rounded border px-2 py-0.5 text-xs font-semibold',
        'border-red-700 bg-red-950 text-amber-200' => $death->cause === PublicDeathCause::Player,
        'border-amber-700 bg-amber-950 text-red-200' => $death->cause === PublicDeathCause::Monster,
        'border-sky-700 bg-sky-950 text-sky-200' => $death->cause === PublicDeathCause::Environment,
        'border-stone-700 bg-stone-950 text-stone-300' => $death->cause === PublicDeathCause::Unknown,
    ])>{{ $causeLabel }}</span>

    @if ($death->cause === PublicDeathCause::Player && $death->killerName !== null)
        <a
            class="underline decoration-stone-500 underline-offset-2 hover:text-amber-300"
            href="{{ public_route('characters.show', ['characterName' => $death->killerName]) }}"
        >{{ $death->killerName }}</a>
    @elseif ($death->cause === PublicDeathCause::Monster)
        <span>{{ $death->killerName }}</span>
    @elseif ($death->cause === PublicDeathCause::Environment)
        <span>{{ __('Field effect') }}</span>
    @endif
</div>
