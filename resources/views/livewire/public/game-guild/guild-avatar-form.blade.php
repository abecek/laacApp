<form wire:submit="save" novalidate class="space-y-4 rounded-lg border border-stone-700 p-4">
    <h3 class="font-semibold text-stone-100">{{ __('Guild avatar') }}</h3>
    <x-forms.image-upload :$policy :$preview wire:model="upload" />
    <x-guild.feedback :$statusMessage />
    <div class="flex flex-wrap justify-end gap-3">
        <button type="button" wire:click="remove" wire:loading.attr="disabled"
            class="min-h-11 rounded border border-red-700 px-3 text-red-200">{{ __('Remove current image') }}</button>
        <x-forms.primary-button wire:loading.attr="disabled">{{ __('Save') }}</x-forms.primary-button>
    </div>
</form>
