<div x-data>
    <dialog wire:ignore.self
        x-effect="$wire.targetId !== null ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
        x-on:cancel.prevent="$wire.close()" aria-labelledby="guild-member-change-title"
        class="laac-dialog laac-dialog--form">
        @if ($targetId !== null)
            <form wire:submit="submit" novalidate class="space-y-5">
                <h2 id="guild-member-change-title" class="laac-dialog-title">
                    {{ app(\App\Application\GameGuild\ViewModels\GuildMemberMessages::class)
                        ->label(\App\Domain\GameGuild\GuildMemberAction::from($action)) }}
                </h2>
                <p class="font-semibold wrap-anywhere text-laac-text">{{ $targetName }}</p>
                <p class="rounded border border-laac-accent-border-muted/50 bg-laac-accent-surface/20 p-3 text-sm text-laac-accent-text">
                    {{ (config('game-guilds.write_backend') === 'bridge'
                    ? __('The change completes after game confirmation. Online characters do not need to log out.')
                    : __('The target character must remain logged out until the game confirms the change.')) }}
                </p>
                <fieldset @disabled($statusMessage !== null) class="space-y-4">
                    @if ($action !== 'leave')
                        <label class="block space-y-2 text-sm text-laac-body">
                            <span>{{ __('Act as') }}</span>
                            <select wire:model="actorId" class="laac-field w-full">
                                <option value="">{{ __('Select character') }}</option>
                                @foreach ($characters as $character)
                                    <option value="{{ $character->id }}">{{ $character->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <label class="flex items-start gap-3 text-sm text-laac-body">
                        <input type="checkbox" wire:model="confirmed" class="mt-1 size-5 shrink-0">
                        <span>{{ __('I confirm this guild membership change.') }}</span>
                    </label>
                </fieldset>
                <x-guild.feedback :$statusMessage />
                <div class="flex flex-wrap justify-end gap-3">
                    <x-forms.primary-button type="button" wire:click="close" variant="secondary">{{ __('Close') }}</x-forms.primary-button>
                    <x-forms.primary-button wire:loading.attr="disabled"
                        :disabled="$statusMessage !== null">{{ __('Confirm') }}</x-forms.primary-button>
                </div>
            </form>
        @endif
    </dialog>
</div>
