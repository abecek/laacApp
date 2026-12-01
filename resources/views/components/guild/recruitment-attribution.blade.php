@props(['request'])

@if ($request->kind === 'invitation')
    <p class="text-xs wrap-anywhere text-laac-muted">
        {{ __('Invited by') }}
        <span class="font-medium text-laac-strong">{{ $request->invited_by_character_name ?? __('Unavailable') }}</span>
    </p>
@endif
@if ($request->state === 'cancelled')
    <p class="text-xs wrap-anywhere text-laac-muted">
        {{ __('Cancelled by') }}
        <span class="font-medium text-laac-strong">{{ $request->cancelled_by_character_name ?? __('Unavailable') }}</span>
    </p>
@endif
