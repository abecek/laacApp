@props(['request'])

@if ($request->kind === 'invitation')
    <p class="text-xs wrap-anywhere text-stone-400">
        {{ __('Invited by') }}
        <span class="font-medium text-stone-200">{{ $request->invited_by_character_name ?? __('Unavailable') }}</span>
    </p>
@endif
@if ($request->state === 'cancelled')
    <p class="text-xs wrap-anywhere text-stone-400">
        {{ __('Cancelled by') }}
        <span class="font-medium text-stone-200">{{ $request->cancelled_by_character_name ?? __('Unavailable') }}</span>
    </p>
@endif
