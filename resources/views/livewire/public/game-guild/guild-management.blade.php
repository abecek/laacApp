@inject('settingsLabels', 'App\Application\GameGuild\GuildSettingsLabels')

<div class="min-w-0 space-y-6">
    <h2 class="text-xl font-semibold wrap-anywhere text-amber-100">{{ $guild->name }}</h2>
    @if (filled($renameReason))
        <p class="break-words text-red-300">
            <strong>{{ __('Reason:') }}</strong>
            <span class="whitespace-pre-wrap">{{ $renameReason }}</span>
        </p>
    @endif
    @if ($canRenameGuild)
        <form wire:submit="renameGuild" @if ($renameCommandId !== null) wire:poll.5s="refreshRename" @endif
            class="space-y-4 rounded-lg border border-stone-700 p-4">
            <label class="block space-y-2 text-sm text-stone-300">
                <span>{{ __('New guild name') }}</span>
                <input wire:model="newGuildName" required maxlength="255"
                    class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
            </label>
            @if ($renameMessage !== null)
                <p role="status" class="text-sm text-amber-200">{{ $renameMessage }}</p>
            @endif
            @error('newGuildName')
                <p role="alert" class="text-sm text-red-300">{{ $message }}</p>
            @enderror
            <x-forms.primary-button wire:loading.attr="disabled" :disabled="$renameCommandId !== null">
                {{ __('Rename guild') }}
            </x-forms.primary-button>
        </form>
    @endif
    @if ($guild->name_hold_operation_id !== null)
        <p role="status" class="text-sm text-amber-300">{{ __('This guild must change its name before making other changes.') }}</p>
    @elseif ($role === 'leader')
        <form wire:submit="save" novalidate class="space-y-4 rounded-lg border border-stone-700 p-4">
            <x-guild.description-fields :$shortDescriptionMaximumLength :$descriptionMaximumLength />
            @if ($actors->count() > 1)
                <label class="block space-y-2 text-sm text-stone-300">
                    <span>{{ __('Character') }}</span>
                    <select wire:model="actorCharacterId"
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                        <option value="">{{ __('Select character') }}</option>
                        @foreach ($actors as $character)
                            <option value="{{ $character->id }}">{{ $character->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="space-y-2 text-sm text-stone-300"><span>{{ __('Recruitment') }}</span>
                    <select wire:model="recruitmentMode"
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                        @foreach (['open', 'invitation_only', 'closed'] as $mode)
                            <option value="{{ $mode }}">{{ __($settingsLabels->recruitmentMode($mode)) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-2 text-sm text-stone-300"><span>{{ __('Who can send invitations') }}</span>
                    <select wire:model="inviterRole"
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                        @foreach (['leader', 'vice_leader', 'member'] as $inviter)
                            <option value="{{ $inviter }}">{{ __($settingsLabels->invitationRole($inviter)) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-2 text-sm text-stone-300"><span>{{ __('Minimum level') }}</span>
                    <input type="number" wire:model="minimumLevel" min="1" max="1000000"
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                </label>
                <label class="flex min-h-11 items-center gap-3 text-sm text-stone-300">
                    <input type="checkbox" wire:model="premiumRequired" class="size-4 accent-amber-400">
                    {{ __('Premium required') }}
                </label>
            </div>
            <p class="text-sm leading-6 text-amber-300">
                {{ __('Only the leader and vice-leaders can review recruitment requests. Member invitations require their approval.') }}
            </p>
            <x-guild.feedback :$statusMessage />
            <div class="flex justify-end">
                <x-forms.primary-button wire:loading.attr="disabled">{{ __('Save') }}</x-forms.primary-button>
            </div>
        </form>
        <livewire:public.game-guild.guild-avatar-form :guild-id="$guild->id" />
        <livewire:public.game-guild.guild-lifecycle-form :guild-id="$guild->id" />
    @endif
    <a class="inline-flex min-h-11 items-center text-sm font-medium text-amber-300 transition hover:text-amber-200"
        href="{{ public_route('guilds.show', ['guildId' => $guild->id]) }}">{{ __('Back') }}</a>
</div>
