@inject('settingsLabels', 'App\Application\GameGuild\GuildSettingsLabels')

@props(['mode', 'tooltipId'])

@php
    $explanation = match ($mode) {
        'open' => __('Guildless characters can submit an application.'),
        'invitation_only' => __('You need an invitation from an authorized guild member to join.'),
        default => __('This guild is not accepting applications or invitations.'),
    };
@endphp

<div>
    <dt class="flex items-center gap-2 text-stone-400">
        {{ __('Recruitment') }}
        <span class="relative inline-flex" x-data="{ showExplanation: false }"
            x-on:mouseenter="showExplanation = true" x-on:mouseleave="showExplanation = false"
            x-on:focusin="showExplanation = true" x-on:focusout="showExplanation = false"
            x-on:click.outside="showExplanation = false" x-on:keydown.escape="showExplanation = false">
            <button type="button" aria-label="{{ __('About recruitment') }}" aria-describedby="{{ $tooltipId }}"
                x-on:click="showExplanation = true"
                class="inline-flex size-6 cursor-help items-center justify-center rounded-full border
                    border-stone-600 text-xs font-semibold text-amber-200 hover:border-amber-400
                    focus-visible:outline-2 focus-visible:outline-amber-300">
                <span aria-hidden="true">?</span>
            </button>
            <span id="{{ $tooltipId }}" role="tooltip" x-cloak x-show="showExplanation"
                class="absolute bottom-full left-1/2 z-20 mb-2 w-64 max-w-[calc(100vw-3rem)] -translate-x-1/2
                    rounded-lg border border-amber-700/60 bg-stone-950 px-3 py-2 text-sm text-amber-100 shadow-lg">
                {{ $explanation }}
            </span>
        </span>
    </dt>
    <dd class="mt-1 text-stone-200">{{ __($settingsLabels->recruitmentMode($mode)) }}</dd>
</div>
