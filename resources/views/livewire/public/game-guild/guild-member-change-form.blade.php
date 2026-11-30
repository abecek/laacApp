<div x-data>
    <dialog wire:ignore.self
        x-effect="$wire.targetId !== null ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
        x-on:cancel.prevent="$wire.close()" aria-labelledby="guild-member-change-title"
        class="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto rounded-xl
            border border-amber-700/50 bg-stone-900 p-5 text-stone-100 shadow-xl backdrop:bg-black/75 sm:p-6">
        @if ($targetId !== null)
            <form wire:submit="submit" novalidate class="space-y-5">
                <h2 id="guild-member-change-title" class="text-xl font-semibold text-amber-100">
                    {{ app(\App\Application\GameGuild\GuildMemberMessages::class)
                        ->label(\App\Domain\GameGuild\GuildMemberAction::from($action)) }}
                </h2>
                <p class="font-semibold wrap-anywhere text-stone-100">{{ $targetName }}</p>
                <p class="rounded border border-amber-700/50 bg-amber-950/20 p-3 text-sm text-amber-200">
                    {{ (config('game-guilds.write_backend') === 'bridge'
                    ? __('The change completes after game confirmation. Online characters do not need to log out.')
                    : __('The target character must remain logged out until the game confirms the change.')) }}
                </p>
                <fieldset @disabled($statusMessage !== null) class="space-y-4">
                    @if ($action !== 'leave')
                        <label class="block space-y-2 text-sm text-stone-300">
                            <span>{{ __('Act as') }}</span>
                            <select wire:model="actorId" class="min-h-11 w-full rounded border border-stone-600
                                bg-stone-950 p-3">
                                <option value="">{{ __('Select character') }}</option>
                                @foreach ($characters as $character)
                                    <option value="{{ $character->id }}">{{ $character->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <label class="flex items-start gap-3 text-sm text-stone-300">
                        <input type="checkbox" wire:model="confirmed" class="mt-1 size-5 shrink-0">
                        <span>{{ __('I confirm this guild membership change.') }}</span>
                    </label>
                </fieldset>
                <x-guild.feedback :$statusMessage />
                <div class="flex flex-wrap justify-end gap-3">
                    <x-forms.primary-button type="button" wire:click="close">{{ __('Close') }}</x-forms.primary-button>
                    <x-forms.primary-button wire:loading.attr="disabled"
                        :disabled="$statusMessage !== null">{{ __('Confirm') }}</x-forms.primary-button>
                </div>
            </form>
        @endif
    </dialog>
</div>
