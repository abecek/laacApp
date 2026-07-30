@props([
    'label',
    'selectedLabel',
    'searchModel',
    'options',
    'selectedValue',
    'selectAction',
    'focusAction' => null,
    'blurAction' => null,
    'placeholder' => 'Search...',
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
    <span class="font-semibold text-stone-200">{{ $label }}</span>

    <input
        class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
            outline-none transition focus:border-amber-300"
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
        class="absolute left-0 right-0 z-30 mt-2 hidden max-h-48 overflow-y-auto rounded border border-stone-800
            bg-stone-950 shadow-xl group-focus-within:block"
    >
        @forelse ($options as $optionValue => $optionLabel)
            <button
                class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-stone-200
                    transition hover:bg-stone-800 hover:text-amber-300
                    {{ $optionValue === $selectedValue ? 'bg-stone-800 text-amber-300' : '' }}"
                type="button"
                wire:mousedown="{{ $selectAction }}(@js($optionValue))"
                x-on:mouseup="$el.blur()"
            >
                <span>{{ $optionLabel }}</span>
                <span class="text-xs text-stone-500">{{ $optionValue }}</span>
            </button>
        @empty
            <span class="block px-3 py-2 text-stone-400">No options found.</span>
        @endforelse
    </div>

    @if ($errorName !== null)
        @error($errorName)
            <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
        @enderror
    @endif
</div>
