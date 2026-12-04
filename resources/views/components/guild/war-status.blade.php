@inject('warLabels', 'App\Application\GameGuild\ViewModels\GuildWarLabels')

@props(['agreement', 'tooltipId'])

@if (in_array($agreement->state, ['scheduled', 'start_pending'], true) && $agreement->scheduled_at !== null)
    <span x-data="{ showStart: false }" class="relative ml-auto inline-flex max-w-full"
        x-on:mouseenter="showStart = true" x-on:mouseleave="showStart = false"
        x-on:focusin="showStart = true" x-on:focusout="showStart = false"
        x-on:click.outside="showStart = false" x-on:keydown.escape="showStart = false">
        <button type="button" x-on:click="showStart = true" aria-describedby="{{ $tooltipId }}"
            class="rounded text-left text-sm text-laac-body underline decoration-dotted underline-offset-4
                focus-visible:outline-2 focus-visible:outline-laac-accent">
            {{ __($warLabels->state($agreement->state)) }}
        </button>
        <span id="{{ $tooltipId }}" role="tooltip" x-cloak x-show="showStart"
            class="laac-tooltip absolute right-0 top-full z-20 mt-2 w-72 max-w-[calc(100vw-3rem)] px-3 py-2 text-sm text-laac-accent-heading">
            {{ __('Scheduled start') }}: {{ $agreement->scheduled_at->copy()->utc()->format('Y-m-d H:i') }} UTC
            @if ($agreement->scheduled_at->lte(now()))
                <span class="mt-1 block text-laac-body">
                    {{ __('Scheduled time has passed. Waiting for game confirmation.') }}
                </span>
            @endif
        </span>
    </span>
@else
    <span class="ml-auto text-sm text-laac-body">{{ __($warLabels->state($agreement->state)) }}</span>
@endif
