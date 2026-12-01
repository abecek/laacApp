@props(['model', 'open', 'closeAction', 'submitAction', 'titleId'])

<dialog wire:ignore.self x-data
    x-effect="$wire.{{ $model }} ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
    x-on:cancel.prevent="$wire.{{ $closeAction }}()" aria-labelledby="{{ $titleId }}"
    {{ $attributes->class(['laac-dialog laac-dialog--form']) }}>
    @if ($open)
        <form wire:submit="{{ $submitAction }}" novalidate class="space-y-5">
            <div class="flex items-start justify-between gap-3">
                <h2 id="{{ $titleId }}" class="laac-dialog-title">{{ $title }}</h2>
                <button type="button" wire:click="{{ $closeAction }}" wire:loading.attr="disabled"
                    class="laac-button laac-button--text laac-button--icon shrink-0"
                    aria-label="{{ __('Close') }}">✕</button>
            </div>
            {{ $slot }}
            <div class="flex flex-wrap justify-end gap-3">
                <x-forms.primary-button type="button" variant="secondary"
                    wire:click="{{ $closeAction }}" wire:loading.attr="disabled">
                    {{ $cancelLabel ?? __('Cancel') }}
                </x-forms.primary-button>
                <x-forms.primary-button wire:loading.attr="disabled">
                    {{ $confirmLabel ?? __('Confirm') }}
                </x-forms.primary-button>
            </div>
        </form>
    @endif
</dialog>
