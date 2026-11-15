@inject('warLabels', 'App\Application\GameGuild\War\GuildWarLabels')

@props(['agreement', 'tooltipId'])

@if (in_array($agreement->state, ['scheduled', 'start_pending'], true) && $agreement->scheduled_at !== null)
    <span x-data="{ showStart: false }" class="relative ml-auto inline-flex max-w-full"
        x-on:mouseenter="showStart = true" x-on:mouseleave="showStart = false"
        x-on:focusin="showStart = true" x-on:focusout="showStart = false"
        x-on:click.outside="showStart = false" x-on:keydown.escape="showStart = false">
        <button type="button" x-on:click="showStart = true" aria-describedby="{{ $tooltipId }}"
            class="rounded text-left text-sm text-stone-300 underline decoration-dotted underline-offset-4
                focus-visible:outline-2 focus-visible:outline-amber-300">
            {{ __($warLabels->state($agreement->state)) }}
        </button>
        <span id="{{ $tooltipId }}" role="tooltip" x-cloak x-show="showStart"
            class="absolute right-0 top-full z-20 mt-2 w-72 max-w-[calc(100vw-3rem)] rounded-lg
                border border-amber-700/60 bg-stone-950 px-3 py-2 text-sm text-amber-100 shadow-lg">
            {{ __('Scheduled start') }}: {{ $agreement->scheduled_at->copy()->utc()->format('Y-m-d H:i') }} UTC
            @if ($agreement->scheduled_at->lte(now()))
                <span class="mt-1 block text-stone-300">
                    {{ __('Scheduled time has passed. Waiting for game confirmation.') }}
                </span>
            @endif
        </span>
    </span>
@else
    <span class="ml-auto text-sm text-stone-300">{{ __($warLabels->state($agreement->state)) }}</span>
@endif
