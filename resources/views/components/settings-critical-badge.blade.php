@php($tooltip = __('Changing a critical setting can affect access, security, or service availability. The note for the setting explains its impact.'))

<x-filament::badge
    color="gray"
    icon="heroicon-m-shield-exclamation"
    size="sm"
    :tooltip="$tooltip"
    :aria-description="$tooltip"
    tabindex="0"
>
    {{ __('Critical setting') }}
</x-filament::badge>
