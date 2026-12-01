<dialog wire:ignore.self
    x-effect="$wire.showDeclaration ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
    x-on:cancel.prevent="$wire.closeModal()" x-on:close="$refs.declarationTrigger?.focus()"
    aria-labelledby="war-declaration-title-{{ $this->getId() }}"
    class="laac-dialog laac-dialog--form theme-scrollbar max-w-xl">
    @if ($showDeclaration)
        <form wire:submit="declare" novalidate class="space-y-5">
            <div class="flex items-start justify-between gap-3">
                <h2 id="war-declaration-title-{{ $this->getId() }}" class="laac-dialog-title">
                    {{ __('Declare war') }}
                </h2>
                <button type="button" wire:click="closeModal" wire:loading.attr="disabled"
                    class="grid size-11 shrink-0 place-items-center rounded text-laac-body hover:bg-laac-raised
                        focus-visible:outline-2 focus-visible:outline-laac-accent"
                    aria-label="{{ __('Close') }}">✕</button>
            </div>
            <div class="space-y-4">
                @if ($guildId !== null)
                    <div class="min-w-0 rounded border border-laac-accent-border-muted/40 bg-laac-accent-surface/20 p-3">
                        <p class="text-xs font-semibold text-laac-muted">{{ __('Opponent') }}</p>
                        <p class="mt-1 font-semibold wrap-anywhere text-laac-accent-heading">
                            {{ $opponent?->name ?? __('The selected guild is no longer available.') }}
                        </p>
                    </div>
                @endif
                <div class="space-y-2">
                    <label for="war-leader-{{ $this->getId() }}" class="block text-sm text-laac-body">
                        {{ __('Declaring leader') }}
                    </label>
                    @if ($declarers->count() === 1 && $declarers->first()->id === $actingGuildId)
                        <p wire:key="war-leader-prefilled"
                            class="rounded border border-laac-border bg-laac-canvas/40 p-3 text-sm wrap-anywhere">
                            <span class="font-semibold text-laac-accent-text">{{ $declarers->first()->leader_name }}</span>
                            <span class="text-laac-body">— {{ $declarers->first()->name }}</span>
                        </p>
                    @else
                        <select id="war-leader-{{ $this->getId() }}" wire:key="war-leader-select"
                            wire:model.live="actingGuildId" autofocus
                            class="laac-field w-full">
                            <option value="0">{{ __('Select leader') }}</option>
                            @foreach ($declarers as $leader)
                                <option value="{{ $leader->id }}">
                                    {{ $leader->leader_name }} — {{ $leader->name }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                </div>
                @if ($guildId === null)
                    <div class="space-y-2">
                        <label for="war-opponent-{{ $this->getId() }}" class="block text-sm text-laac-body">
                            {{ __('Opponent') }}
                        </label>
                        @if ($opponent)
                            <div class="flex min-w-0 items-center justify-between gap-3 rounded
                                border border-laac-accent-border-muted/40 bg-laac-accent-surface/20 p-3">
                                <span class="font-semibold wrap-anywhere text-laac-accent-heading">{{ $opponent->name }}</span>
                                <x-forms.primary-button type="button" wire:click="clearOpponent">
                                    {{ __('Change') }}
                                </x-forms.primary-button>
                            </div>
                        @else
                            <input id="war-opponent-{{ $this->getId() }}" type="search" maxlength="100"
                                wire:model.live.debounce.400ms="enemySearch" autocomplete="off"
                                @disabled($actingGuildId < 1)
                                placeholder="{{ __('Search guilds') }}"
                                class="laac-field w-full p-3 disabled:cursor-not-allowed disabled:opacity-50">
                            <p class="text-xs text-laac-muted">{{ __('Type a guild name and select a result.') }}</p>
                            @if (trim($enemySearch) !== '' && $actingGuildId > 0)
                                <ul class="theme-scrollbar max-h-48 overflow-y-auto rounded border border-laac-border"
                                    aria-label="{{ __('Search results') }}">
                                    @forelse ($enemies as $enemy)
                                        <li wire:key="war-opponent-{{ $enemy->id }}">
                                            <button type="button" wire:click="selectOpponent({{ $enemy->id }})"
                                                class="min-h-11 w-full px-3 py-2 text-left wrap-anywhere text-laac-accent-text
                                                    hover:bg-laac-raised focus-visible:outline-2
                                                    focus-visible:outline-laac-accent">{{ $enemy->name }}</button>
                                        </li>
                                    @empty
                                        <li class="p-3 text-sm text-laac-muted">{{ __('No matching guilds.') }}</li>
                                    @endforelse
                                </ul>
                            @endif
                        @endif
                    </div>
                @endif
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="space-y-2 text-sm text-laac-body">{{ __('Duration (days)') }}
                        <select wire:model="days"
                            class="laac-field w-full">
                            @foreach ($durations as $duration)
                                <option value="{{ $duration }}">{{ $duration }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="space-y-2 text-sm text-laac-body">{{ __('Frag limit') }}
                        <select wire:model="frags"
                            class="laac-field w-full">
                            @foreach ($limits as $limit)
                                <option value="{{ $limit }}">{{ $limit }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                @if (config('game-guild-wars.unilateral_enabled'))
                    <label class="flex flex-wrap items-center gap-2 text-sm text-laac-body">
                        <input type="checkbox" wire:model="unilateral">{{ __('Without opponent consent') }}
                        <span>({{ config('game-guild-wars.unilateral_notice_minutes') }}
                            {{ __('minutes notice') }})</span>
                    </label>
                @endif
            </div>
            <p class="text-sm text-laac-accent-text">
                {{ __('Confirm the war conditions? They cannot be edited afterwards.') }}
            </p>
            @if ($errors->any())
                <ul role="alert" aria-live="polite"
                    class="space-y-1 laac-feedback laac-state-danger p-3 text-sm">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <div class="flex flex-wrap justify-end gap-3">
                <x-forms.primary-button type="button" wire:click="closeModal" wire:loading.attr="disabled" variant="secondary">
                    {{ __('Cancel') }}
                </x-forms.primary-button>
                <x-forms.primary-button wire:loading.attr="disabled"
                    :disabled="$declarers->isEmpty() || $actingGuildId < 1 || $opponent === null">
                    {{ __('Confirm') }}
                </x-forms.primary-button>
            </div>
        </form>
    @endif
</dialog>
