@inject('settingsLabels', 'App\Application\GameGuild\ViewModels\GuildSettingsLabels')

<div class="min-w-0 space-y-6">
    <h2 class="text-xl font-semibold wrap-anywhere text-laac-accent-heading">{{ $guild->name }}</h2>
    @if (filled($renameReason))
        <p class="break-words text-laac-danger-marker">
            <strong>{{ __('Reason:') }}</strong>
            <span class="whitespace-pre-wrap">{{ $renameReason }}</span>
        </p>
    @endif
    @if ($canRenameGuild)
        <form wire:submit="renameGuild" @if ($renameCommandId !== null) wire:poll.5s="refreshRename" @endif
            class="space-y-4 laac-panel laac-panel--outline">
            <label class="block space-y-2 text-sm text-laac-body">
                <span>{{ __('New guild name') }}</span>
                <input wire:model="newGuildName" required maxlength="255"
                    class="laac-field w-full">
            </label>
            @if ($renameMessage !== null)
                <p role="status" class="text-sm text-laac-accent-text">{{ $renameMessage }}</p>
            @endif
            @error('newGuildName')
                <p role="alert" class="text-sm text-laac-danger-marker">{{ $message }}</p>
            @enderror
            <x-forms.primary-button wire:loading.attr="disabled" :disabled="$renameCommandId !== null">
                {{ __('Rename guild') }}
            </x-forms.primary-button>
        </form>
    @endif
    @if ($guild->name_hold_operation_id !== null)
        <p role="status" class="text-sm text-laac-accent">{{ __('This guild must change its name before making other changes.') }}</p>
    @elseif ($role === 'leader')
        <form wire:submit="save" novalidate class="space-y-4 laac-panel laac-panel--outline">
            <x-guild.description-fields :$shortDescriptionMaximumLength :$descriptionMaximumLength />
            @if ($actors->count() > 1)
                <label class="block space-y-2 text-sm text-laac-body">
                    <span>{{ __('Character') }}</span>
                    <select wire:model="actorCharacterId"
                        class="laac-field w-full">
                        <option value="">{{ __('Select character') }}</option>
                        @foreach ($actors as $character)
                            <option value="{{ $character->id }}">{{ $character->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="space-y-2 text-sm text-laac-body"><span>{{ __('Recruitment') }}</span>
                    <select wire:model="recruitmentMode"
                        class="laac-field w-full">
                        @foreach (['open', 'invitation_only', 'closed'] as $mode)
                            <option value="{{ $mode }}">{{ __($settingsLabels->recruitmentMode($mode)) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-2 text-sm text-laac-body"><span>{{ __('Who can send invitations') }}</span>
                    <select wire:model="inviterRole"
                        class="laac-field w-full">
                        @foreach (['leader', 'vice_leader', 'member'] as $inviter)
                            <option value="{{ $inviter }}">{{ __($settingsLabels->invitationRole($inviter)) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-2 text-sm text-laac-body"><span>{{ __('Minimum level') }}</span>
                    <input type="number" wire:model="minimumLevel" min="1" max="1000000"
                        class="laac-field w-full">
                </label>
                <label class="flex min-h-11 items-center gap-3 text-sm text-laac-body">
                    <input type="checkbox" wire:model="premiumRequired" class="size-4 accent-laac-accent-strong">
                    {{ __('Premium required') }}
                </label>
            </div>
            <p class="text-sm leading-6 text-laac-accent">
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
    <a class="laac-link inline-flex min-h-11 items-center text-sm font-medium"
        href="{{ public_route('guilds.show', ['guildId' => $guild->id]) }}">{{ __('Back') }}</a>
</div>
