<form wire:submit="save" novalidate class="space-y-4 laac-panel laac-panel--outline">
    <h3 class="font-semibold text-laac-text">{{ __('Guild avatar') }}</h3>
    <x-forms.image-upload :$policy :$preview wire:model="upload" />
    <x-guild.feedback :$statusMessage />
    <div class="flex flex-wrap justify-end gap-3">
        <button type="button" wire:click="remove" wire:loading.attr="disabled"
            class="laac-button laac-button--danger">{{ __('Remove current image') }}</button>
        <x-forms.primary-button wire:loading.attr="disabled">{{ __('Save') }}</x-forms.primary-button>
    </div>
</form>
