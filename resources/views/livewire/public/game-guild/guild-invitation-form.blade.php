<div x-data>
    @if ($modal)
        @if ($options->isNotEmpty())
            <x-forms.primary-button type="button" wire:click="openModal" wire:loading.attr="disabled"
                x-ref="invitationTrigger">{{ __('Invite to guild') }}</x-forms.primary-button>
        @endif
        <dialog wire:ignore.self
            x-effect="$wire.showModal ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
            x-on:cancel.prevent="$wire.closeModal()" x-on:close="$refs.invitationTrigger?.focus()"
            aria-labelledby="guild-invitation-title"
            class="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto rounded-xl
                border border-amber-700/50 bg-stone-900 p-5 text-stone-100 shadow-xl backdrop:bg-black/75 sm:p-6">
            @if ($showModal)
                <form wire:submit="invite" novalidate class="space-y-5">
                    <h2 id="guild-invitation-title" class="text-xl font-semibold text-amber-100">
                        {{ __('Invite to guild') }}
                    </h2>
                    <fieldset @disabled($statusMessage !== null) class="space-y-4">
                        <x-guild.invitation-fields :$options :$modal :$targetCharacterName />
                    </fieldset>
                    <x-guild.feedback :$statusMessage />
                    <div class="flex flex-wrap justify-end gap-3">
                        <x-forms.primary-button type="button" wire:click="closeModal" wire:loading.attr="disabled">
                            {{ __('Close') }}
                        </x-forms.primary-button>
                        <x-forms.primary-button wire:loading.attr="disabled"
                            :disabled="$statusMessage !== null || $options->isEmpty()">
                            {{ __('Send invitation') }}
                        </x-forms.primary-button>
                    </div>
                </form>
            @endif
        </dialog>
    @else
        <form wire:submit="invite" novalidate class="space-y-4 rounded-lg border border-stone-700 p-4">
            <h3 class="font-semibold text-stone-100">{{ __('Invite character') }}</h3>
            <x-guild.invitation-fields :$options :$modal :$targetCharacterName />
            <x-guild.feedback :$statusMessage />
            <div class="flex justify-end">
                <x-forms.primary-button wire:loading.attr="disabled" :disabled="$options->isEmpty()">
                    {{ __('Send invitation') }}
                </x-forms.primary-button>
            </div>
        </form>
    @endif
</div>
