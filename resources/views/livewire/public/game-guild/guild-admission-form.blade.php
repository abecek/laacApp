<div x-data>
    <dialog wire:ignore.self
        x-effect="$wire.requestId !== null ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
        x-on:cancel.prevent="$wire.close()" aria-labelledby="guild-admission-title"
        class="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto rounded-xl
            border border-amber-700/50 bg-stone-900 p-5 text-stone-100 shadow-xl backdrop:bg-black/75 sm:p-6">
        @if ($requestId !== null)
            <form wire:submit="submit" novalidate class="space-y-4">
                <h2 id="guild-admission-title" class="text-xl font-semibold text-amber-100">
                    {{ __('Accept application') }}
                </h2>
                <p class="text-sm text-amber-200">
                    {{ (config('game-guilds.write_backend') === 'bridge'
                    ? __('Admission completes after game confirmation. Online characters do not need to log out.')
                    : __('The joining character must be logged out. Admission completes after game confirmation.')) }}
                </p>
                <label class="block space-y-2 text-sm text-stone-300"><span>{{ __('Approve as') }}</span>
                    <select wire:model="characterId" autofocus @disabled($statusMessage !== null)
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                        <option value="">{{ __('Select character') }}</option>
                        @foreach ($characters as $character)
                            <option value="{{ $character->id }}">{{ $character->name }}</option>
                        @endforeach
                    </select>
                </label>
                <x-guild.feedback :$statusMessage />
                <div class="flex flex-wrap justify-end gap-3">
                    <x-forms.primary-button type="button" wire:click="close">{{ __('Close') }}</x-forms.primary-button>
                    <x-forms.primary-button :disabled="$statusMessage !== null || count($characters) === 0"
                        wire:loading.attr="disabled">{{ __('Accept application') }}</x-forms.primary-button>
                </div>
            </form>
        @endif
    </dialog>
</div>
