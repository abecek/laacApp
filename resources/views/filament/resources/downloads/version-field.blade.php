<div class="grid gap-2">
    <label for="{{ $versionFieldId }}" class="text-sm font-medium">Version</label>
    <x-filament::input.wrapper :valid="empty($versionError)">
        <x-filament::input :id="$versionFieldId" name="version"
            :value="is_string($versionValue ?? null) ? $versionValue : null" required maxlength="64"
            :readonly="$versionReadOnly ?? false" placeholder="1.4.2 or 2026.11-beta"
            aria-invalid="{{ empty($versionError) ? 'false' : 'true' }}"
            aria-describedby="{{ $versionFieldId }}-help{{ empty($versionError) ? '' : ' '.$versionFieldId.'-error' }}" />
    </x-filament::input.wrapper>
    @if (!empty($versionError))
        <p id="{{ $versionFieldId }}-error" role="alert" class="text-sm text-danger-600">{{ $versionError }}</p>
    @endif
    <p id="{{ $versionFieldId }}-help" class="text-sm text-gray-500 dark:text-gray-400">
        @if ($versionReadOnly ?? false)
            Only draft versions can be renamed.
        @else
            @isset($previousVersion)
                <span class="mb-1 block text-gray-700 dark:text-gray-200">
                    Last added version <strong class="font-mono font-semibold wrap-anywhere">{{ $previousVersion }}</strong>
                </span>
            @endisset
            For example, 1.4.2, v2 or 2026.11-beta. Start with A–Z, a–z or 0–9. Dots, hyphens and underscores are also
            allowed after the first character. Up to 64 characters. Versions must be unique within this resource.
            The name latest is reserved.
        @endif
    </p>
</div>
