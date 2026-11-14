@props(['model', 'open', 'closeAction', 'submitAction', 'titleId'])

<dialog wire:ignore.self x-data
    x-effect="$wire.{{ $model }} ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
    x-on:cancel.prevent="$wire.{{ $closeAction }}()" aria-labelledby="{{ $titleId }}"
    {{ $attributes->class(['fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto
        rounded-xl border border-amber-700/50 bg-stone-900 p-5 text-stone-100 shadow-xl
        backdrop:bg-black/75 sm:p-6']) }}>
    @if ($open)
        <form wire:submit="{{ $submitAction }}" novalidate class="space-y-5">
            <div class="flex items-start justify-between gap-3">
                <h2 id="{{ $titleId }}" class="text-xl font-semibold text-amber-100">{{ $title }}</h2>
                <button type="button" wire:click="{{ $closeAction }}" wire:loading.attr="disabled"
                    class="grid size-11 shrink-0 place-items-center rounded text-stone-300 hover:bg-stone-800
                        focus-visible:outline-2 focus-visible:outline-amber-300"
                    aria-label="{{ __('Close') }}">✕</button>
            </div>
            {{ $slot }}
            <div class="flex flex-wrap justify-end gap-3">
                <x-forms.primary-button type="button" wire:click="{{ $closeAction }}" wire:loading.attr="disabled">
                    {{ $cancelLabel ?? __('Cancel') }}
                </x-forms.primary-button>
                <x-forms.primary-button wire:loading.attr="disabled">
                    {{ $confirmLabel ?? __('Confirm') }}
                </x-forms.primary-button>
            </div>
        </form>
    @endif
</dialog>
