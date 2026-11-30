<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <x-filament::input.wrapper :disabled="$isDisabled()" :valid="! $errors->has($getStatePath())">
        <x-filament::input
            :id="$getId()"
            :disabled="$isDisabled()"
            :data-settings-secret="$settingKey"
            :placeholder="$secretMask"
            type="password"
            autocomplete="new-password"
            maxlength="2048"
        />
    </x-filament::input.wrapper>
</x-dynamic-component>
