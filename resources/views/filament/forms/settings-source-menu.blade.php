@include('filament.forms.settings-environment-key', ['envKey' => $envKey])

<div class="ms-auto flex min-w-0 flex-wrap items-center justify-end gap-1.5">
    @if ($disabledLabel !== null)
        <span class="inline-flex shrink-0 text-gray-500 dark:text-gray-400" title="{{ $disabledLabel }}">
            <x-filament::icon icon="heroicon-m-no-symbol" class="size-4" aria-hidden="true" />
            <span class="sr-only">{{ $disabledLabel }}</span>
        </span>
    @endif

    @if ($isCritical)
        <x-settings-critical-badge />
    @endif

    @if ($unitBadge !== null)
        <x-filament::badge
            color="info"
            size="sm"
            :tooltip="$unitHelp"
            :aria-description="$unitHelp"
            tabindex="0"
        >
            <code>{{ $unitBadge }}</code>
        </x-filament::badge>
    @endif

    <x-filament::badge :color="$pending ? 'warning' : 'gray'" :tooltip="$defaultHelp" size="sm" aria-live="polite">
        {{ $pending ? __(':source after save', ['source' => $source]) : $source }}
    </x-filament::badge>

    @if ($options !== [])
        <x-filament::dropdown placement="bottom-end" :shift="true">
            <x-slot name="trigger">
                <x-filament::icon-button
                    icon="heroicon-m-ellipsis-horizontal"
                    color="gray"
                    size="sm"
                    :label="$menuLabel"
                    :tooltip="$menuLabel"
                />
            </x-slot>

            <x-filament::dropdown.list>
                @foreach ($options as $action => $label)
                    <x-filament::dropdown.list.item
                        x-on:click="close()"
                        wire:click="stageSourceAction('{{ $key }}', '{{ $action }}')"
                        :loading-indicator="false"
                    >
                        {{ $label }}
                    </x-filament::dropdown.list.item>
                @endforeach
            </x-filament::dropdown.list>
        </x-filament::dropdown>
    @endif
</div>
