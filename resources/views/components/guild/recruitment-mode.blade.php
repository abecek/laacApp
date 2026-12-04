@inject('settingsLabels', 'App\Application\GameGuild\ViewModels\GuildSettingsLabels')

@props(['mode', 'tooltipId'])

@php
    $explanation = match ($mode) {
        'open' => __('Guildless characters can submit an application.'),
        'invitation_only' => __('You need an invitation from an authorized guild member to join.'),
        default => __('This guild is not accepting applications or invitations.'),
    };
@endphp

<div>
    <dt class="flex items-center gap-2 text-laac-muted">
        {{ __('Recruitment') }}
        <span class="relative inline-flex" x-data="{ showExplanation: false }"
            x-on:mouseenter="showExplanation = true" x-on:mouseleave="showExplanation = false"
            x-on:focusin="showExplanation = true" x-on:focusout="showExplanation = false"
            x-on:click.outside="showExplanation = false" x-on:keydown.escape="showExplanation = false">
            <button type="button" aria-label="{{ __('About recruitment') }}" aria-describedby="{{ $tooltipId }}"
                x-on:click="showExplanation = true"
                class="inline-flex size-6 cursor-help items-center justify-center rounded-full border
                    border-laac-border-strong text-xs font-semibold text-laac-accent-text hover:border-laac-accent-strong
                    focus-visible:outline-2 focus-visible:outline-laac-accent">
                <span aria-hidden="true">?</span>
            </button>
            <span id="{{ $tooltipId }}" role="tooltip" x-cloak x-show="showExplanation"
                class="laac-tooltip absolute bottom-full left-1/2 z-20 mb-2 w-64 max-w-[calc(100vw-3rem)] -translate-x-1/2 px-3 py-2 text-sm text-laac-accent-heading">
                {{ $explanation }}
            </span>
        </span>
    </dt>
    <dd class="mt-1 text-laac-strong">{{ __($settingsLabels->recruitmentMode($mode)) }}</dd>
</div>
