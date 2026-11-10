<div x-data="{ showReason: false }">
    @if (count($characters) === 0)
        <div class="relative max-w-full cursor-not-allowed rounded" tabindex="0" role="group"
            x-ref="applicationTrigger"
            aria-label="{{ __('Apply to guild') }}" aria-describedby="guild-application-unavailable-{{ $guildId }}"
            x-on:mouseenter="showReason = true" x-on:mouseleave="showReason = false"
            x-on:focusin="showReason = true" x-on:focusout="showReason = false"
            x-on:click="showReason = true" x-on:click.outside="showReason = false"
            x-on:keydown.escape="showReason = false">
            <button type="button" disabled aria-disabled="true"
                class="pointer-events-none inline-flex min-h-11 items-center justify-center rounded border
                    border-stone-700 bg-stone-950/30 px-4 py-2 text-sm font-semibold text-stone-500">
                {{ __('Apply to guild') }}
            </button>
            <span id="guild-application-unavailable-{{ $guildId }}" role="tooltip" x-cloak x-show="showReason"
                class="absolute right-0 bottom-full z-20 mb-2 w-64 max-w-[calc(100vw-3rem)] rounded-lg
                    border border-amber-700/60 bg-stone-950 px-3 py-2 text-sm text-amber-100 shadow-lg">
                {{ __('You have no available characters without a guild.') }}
            </span>
        </div>
    @else
    <x-forms.primary-button type="button" wire:click="openModal" wire:loading.attr="disabled"
        x-ref="applicationTrigger">{{ __('Apply to guild') }}</x-forms.primary-button>
    @endif

    <dialog wire:ignore.self
        x-effect="$wire.showModal ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
        x-on:cancel.prevent="$wire.closeModal()" x-on:close="$refs.applicationTrigger.focus()"
        aria-labelledby="guild-application-title-{{ $guildId }}"
        class="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto rounded-xl
            border border-amber-700/50 bg-stone-900 p-5 text-stone-100 shadow-xl backdrop:bg-black/75 sm:p-6">
        @if ($showModal)
            <form wire:submit="submit" novalidate class="space-y-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="guild-application-title-{{ $guildId }}" class="text-xl font-semibold text-amber-100">
                        {{ __('Apply to guild') }}
                    </h2>
                    <button type="button" wire:click="closeModal" wire:loading.attr="disabled"
                        class="grid size-11 shrink-0 place-items-center rounded text-stone-300 hover:bg-stone-800
                            focus-visible:outline-2 focus-visible:outline-amber-300"
                        aria-label="{{ __('Close') }}">✕</button>
                </div>
                <fieldset @disabled($statusMessage !== null) class="space-y-4">
                    <label class="block space-y-2 text-sm text-stone-300">
                        <span>{{ __('Character') }}</span>
                        <select wire:model="characterId" autofocus
                            class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                            <option value="">{{ __('Select character') }}</option>
                            @foreach ($characters as $character)
                                <option value="{{ $character->id }}">{{ $character->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block space-y-2 text-sm text-stone-300">
                        <span>{{ __('Message') }}</span>
                        <textarea wire:model="message" rows="4" maxlength="2000"
                            class="w-full rounded border border-stone-600 bg-stone-950 p-3"></textarea>
                    </label>
                </fieldset>
                <x-guild.feedback :$statusMessage />
                <div class="flex flex-wrap justify-end gap-3">
                    <x-forms.primary-button type="button" wire:click="closeModal" wire:loading.attr="disabled">
                        {{ __('Close') }}
                    </x-forms.primary-button>
                    <x-forms.primary-button wire:loading.attr="disabled"
                        :disabled="$statusMessage !== null || count($characters) === 0">
                        {{ __('Submit application') }}
                    </x-forms.primary-button>
                </div>
            </form>
        @endif
    </dialog>
</div>
