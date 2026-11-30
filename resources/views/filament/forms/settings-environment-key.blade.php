@php($tooltip = '<code class="wrap-anywhere select-text" data-settings-key-value tabindex="0">'.e($envKey).'</code>')

<x-filament::icon-button
    icon="heroicon-o-information-circle"
    :label="__('Environment key :key', ['key' => $envKey])"
    title=""
    color="gray"
    size="sm"
    :data-settings-key-tooltip="$tooltip"
    x-tooltip="settingsKeyTooltip($el, $store.theme)"
    x-on:click="selectSettingsKey($el)"
    x-on:keydown.escape.stop="$el._tippy?.hide()"
/>
