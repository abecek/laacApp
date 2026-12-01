<div x-data>
    <dialog wire:ignore.self
        x-effect="$wire.requestId !== null ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
        x-on:cancel.prevent="$wire.close()" aria-labelledby="guild-admission-title"
        class="laac-dialog laac-dialog--form">
        @if ($requestId !== null)
            <form wire:submit="submit" novalidate class="space-y-4">
                <h2 id="guild-admission-title" class="laac-dialog-title">
                    {{ __('Accept application') }}
                </h2>
                <p class="text-sm text-laac-accent-text">
                    {{ (config('game-guilds.write_backend') === 'bridge'
                    ? __('Admission completes after game confirmation. Online characters do not need to log out.')
                    : __('The joining character must be logged out. Admission completes after game confirmation.')) }}
                </p>
                <label class="block space-y-2 text-sm text-laac-body"><span>{{ __('Approve as') }}</span>
                    <select wire:model="characterId" autofocus @disabled($statusMessage !== null)
                        class="laac-field w-full">
                        <option value="">{{ __('Select character') }}</option>
                        @foreach ($characters as $character)
                            <option value="{{ $character->id }}">{{ $character->name }}</option>
                        @endforeach
                    </select>
                </label>
                <x-guild.feedback :$statusMessage />
                <div class="flex flex-wrap justify-end gap-3">
                    <x-forms.primary-button type="button" wire:click="close" variant="secondary">{{ __('Close') }}</x-forms.primary-button>
                    <x-forms.primary-button :disabled="$statusMessage !== null || count($characters) === 0"
                        wire:loading.attr="disabled">{{ __('Accept application') }}</x-forms.primary-button>
                </div>
            </form>
        @endif
    </dialog>
</div>
