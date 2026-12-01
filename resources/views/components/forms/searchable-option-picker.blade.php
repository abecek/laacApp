@props([
    'label',
    'selectedLabel',
    'searchModel',
    'options',
    'selectedValue',
    'selectAction',
    'focusAction' => null,
    'blurAction' => null,
    'placeholder' => __('Search...'),
    'errorName' => null,
])

@php
    /** @var string $label */
    /** @var string $selectedLabel */
    /** @var string $searchModel */
    /** @var array<string, string> $options */
    /** @var string $selectedValue */
    /** @var string $selectAction */
    /** @var string|null $focusAction */
    /** @var string|null $blurAction */
    /** @var string $placeholder */
    /** @var string|null $errorName */
@endphp

<div class="group relative block text-sm">
    <span class="laac-field-label">{{ $label }}</span>

    <input
        class="laac-field mt-2 w-full"
        type="text"
        wire:model.live.debounce.150ms="{{ $searchModel }}"
        placeholder="{{ $selectedLabel !== '' ? $selectedLabel : $placeholder }}"
        autocomplete="off"
        @if ($focusAction !== null)
            wire:focus="{{ $focusAction }}"
        @endif
        @if ($blurAction !== null)
            wire:blur="{{ $blurAction }}"
        @endif
    >

    <div
        class="absolute left-0 right-0 z-30 mt-2 hidden max-h-48 overflow-y-auto rounded border border-laac-border-soft
            bg-laac-canvas shadow-xl group-focus-within:block"
    >
        @forelse ($options as $optionValue => $optionLabel)
            <button
                class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-laac-strong
                    transition hover:bg-laac-raised hover:text-laac-accent
                    {{ $optionValue === $selectedValue ? 'bg-laac-raised text-laac-accent' : '' }}"
                type="button"
                wire:mousedown="{{ $selectAction }}(@js($optionValue))"
                x-on:mouseup="$el.blur()"
            >
                <span>{{ $optionLabel }}</span>
                <span class="text-xs text-laac-dim">{{ $optionValue }}</span>
            </button>
        @empty
            <span class="block px-3 py-2 text-laac-muted">{{ __('No options found.') }}</span>
        @endforelse
    </div>

    @if ($errorName !== null)
        @error($errorName)
            <span class="laac-field-error mt-2">{{ $message }}</span>
        @enderror
    @endif
</div>
