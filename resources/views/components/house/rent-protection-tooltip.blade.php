@props(['house', 'tooltipId'])

<span class="relative inline-flex shrink-0" x-data="{ showProtection: false }"
    x-on:mouseenter="showProtection = true" x-on:mouseleave="showProtection = false"
    x-on:focusin="showProtection = true" x-on:focusout="showProtection = false"
    x-on:click.outside="showProtection = false" x-on:keydown.escape="showProtection = false">
    <button type="button" x-on:click="showProtection = true"
        aria-label="{{ __('About rent protection') }}"
        aria-describedby="{{ $tooltipId }}"
        class="inline-flex size-5 cursor-help items-center justify-center rounded-full border
            border-stone-600 font-semibold hover:border-amber-400
            focus-visible:outline-2 focus-visible:outline-amber-300">
        <span aria-hidden="true">i</span>
    </button>
    <span id="{{ $tooltipId }}" role="tooltip" x-cloak x-show="showProtection"
        class="absolute right-0 bottom-full z-20 mb-2 w-64 max-w-[calc(100vw-3rem)]
            rounded-lg border border-amber-700/60 bg-stone-950 px-3 py-2 text-left text-sm
            text-amber-100 shadow-lg">
        @if ($house->owner_kind === 'guild' || $house->guild_external_id !== null)
            {{ __('Pay the overdue rent by this date to avoid an administrator review of your guild house.') }}
        @else
            {{ __('Pay the overdue rent by this date to keep your house. If it remains unpaid, the house will become available to other players.') }}
        @endif
    </span>
</span>
