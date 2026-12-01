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
    class="laac-dialog laac-dialog--form">
    @if ($showModal)
        <form wire:submit="save" x-on:submit="cancelClose()" x-on:change="cancelClose()"
            novalidate class="space-y-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 id="character-image-title" class="laac-dialog-title">
                        {{ $kind === 'avatar' ? __('Set Avatar') : __('Set Background') }}
                    </h2>
                    <p class="mt-1 wrap-anywhere text-sm text-laac-muted">{{ $characterName }}</p>
                </div>
                <button type="button" wire:click="closeModal" x-bind:disabled="uploading"
                    wire:loading.attr="disabled" class="min-h-11 min-w-11 text-laac-body"
                    aria-label="{{ __('Close') }}">✕</button>
            </div>
            @if ($currentUrl)
                <div class="space-y-2">
                    <p class="text-sm text-laac-muted">{{ __('Current image') }}</p>
                    <img src="{{ $currentUrl }}" alt="{{ __('Current image') }}"
                        class="max-h-40 max-w-full rounded-lg border border-laac-accent-border/25 object-contain">
                </div>
            @endif
            <x-forms.image-upload wire:model="upload" :$policy wire:key="image-upload-{{ $characterId }}-{{ $kind }}"
                :preview="$upload && !$errors->has('upload') ? $upload->temporaryUrl() : null" />
            <p wire:loading wire:target="upload" role="status" class="text-sm text-laac-accent-text">
                {{ __('Uploading image…') }}
            </p>
            @if ($errors->any())
                <ul role="alert" class="space-y-2 laac-feedback laac-state-danger p-4 text-sm">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($statusMessage)
                <p role="status" class="text-sm text-laac-success-text">{{ $statusMessage }}</p>
            @endif
            <fieldset x-bind:disabled="uploading" class="flex flex-wrap justify-end gap-3">
                @if ($currentUrl)
                    <button type="button" wire:click="remove" x-on:click="cancelClose()" wire:loading.attr="disabled"
                        class="laac-button laac-button--danger">
                        {{ __('Remove current image') }}
                    </button>
                @endif
                <button type="submit" wire:loading.attr="disabled"
                    @disabled(!$upload || $errors->has('upload'))
                    class="min-h-11 rounded border border-laac-accent-border bg-laac-accent-surface px-4 py-2 text-sm
                        text-laac-accent-heading disabled:cursor-not-allowed disabled:opacity-40">{{ __('Save') }}</button>
            </fieldset>
        </form>
    @endif
</dialog>
