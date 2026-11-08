<dialog wire:ignore.self x-data="characterImageDialog()"
    x-effect="if (!$wire.showModal || !$wire.statusMessage) cancelClose();
        $wire.showModal ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
    x-on:character-image-saved="scheduleClose()"
    x-on:edit-character-image.window="cancelClose()"
    x-on:livewire-upload-start="cancelClose(); uploading = true"
    x-on:livewire-upload-finish="uploading = false"
    x-on:livewire-upload-error="uploading = false"
    x-on:livewire-upload-cancel="uploading = false"
    x-on:cancel.prevent="if (!uploading) $wire.closeModal()"
    x-on:click.self="if (!uploading) $wire.closeModal()"
    aria-labelledby="character-image-title"
    class="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto rounded-xl
        border border-amber-700/50 bg-stone-900 p-5 text-stone-100 shadow-xl backdrop:bg-black/75 sm:p-6">
    @if ($showModal)
        <form wire:submit="save" x-on:submit="cancelClose()" x-on:change="cancelClose()"
            novalidate class="space-y-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 id="character-image-title" class="text-xl font-semibold text-amber-100">
                        {{ $kind === 'avatar' ? __('Set Avatar') : __('Set Background') }}
                    </h2>
                    <p class="mt-1 wrap-anywhere text-sm text-stone-400">{{ $characterName }}</p>
                </div>
                <button type="button" wire:click="closeModal" x-bind:disabled="uploading"
                    wire:loading.attr="disabled" class="min-h-11 min-w-11 text-stone-300"
                    aria-label="{{ __('Close') }}">✕</button>
            </div>
            @if ($currentUrl)
                <div class="space-y-2">
                    <p class="text-sm text-stone-400">{{ __('Current image') }}</p>
                    <img src="{{ $currentUrl }}" alt="{{ __('Current image') }}"
                        class="max-h-40 max-w-full rounded-lg border border-amber-500/25 object-contain">
                </div>
            @endif
            <x-forms.image-upload wire:model="upload" :$policy wire:key="image-upload-{{ $characterId }}-{{ $kind }}"
                :preview="$upload && !$errors->has('upload') ? $upload->temporaryUrl() : null" />
            <p wire:loading wire:target="upload" role="status" class="text-sm text-amber-200">
                {{ __('Uploading image…') }}
            </p>
            @if ($errors->any())
                <ul role="alert" class="space-y-2 rounded border border-red-700 bg-red-950/40 p-4 text-sm text-red-200">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($statusMessage)
                <p role="status" class="text-sm text-emerald-200">{{ $statusMessage }}</p>
            @endif
            <fieldset x-bind:disabled="uploading" class="flex flex-wrap justify-end gap-3">
                @if ($currentUrl)
                    <button type="button" wire:click="remove" x-on:click="cancelClose()" wire:loading.attr="disabled"
                        class="min-h-11 rounded border border-red-700 px-3 py-2 text-sm text-red-200">
                        {{ __('Remove current image') }}
                    </button>
                @endif
                <button type="submit" wire:loading.attr="disabled"
                    @disabled(!$upload || $errors->has('upload'))
                    class="min-h-11 rounded border border-amber-500 bg-amber-950 px-4 py-2 text-sm
                        text-amber-100 disabled:cursor-not-allowed disabled:opacity-40">{{ __('Save') }}</button>
            </fieldset>
        </form>
    @endif
</dialog>
