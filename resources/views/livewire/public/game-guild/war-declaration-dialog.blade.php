<dialog wire:ignore.self
    x-effect="$wire.showDeclaration ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
    x-on:cancel.prevent="$wire.closeModal()" x-on:close="$refs.declarationTrigger?.focus()"
    aria-labelledby="war-declaration-title-{{ $this->getId() }}"
    class="theme-scrollbar fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-xl overflow-y-auto rounded-xl
        border border-amber-700/50 bg-stone-900 p-5 text-stone-100 shadow-xl backdrop:bg-black/75 sm:p-6">
    @if ($showDeclaration)
        <form wire:submit="declare" novalidate class="space-y-5">
            <div class="flex items-start justify-between gap-3">
                <h2 id="war-declaration-title-{{ $this->getId() }}" class="text-xl font-semibold text-amber-100">
                    {{ __('Declare war') }}
                </h2>
                <button type="button" wire:click="closeModal" wire:loading.attr="disabled"
                    class="grid size-11 shrink-0 place-items-center rounded text-stone-300 hover:bg-stone-800
                        focus-visible:outline-2 focus-visible:outline-amber-300"
                    aria-label="{{ __('Close') }}">✕</button>
            </div>
            <div class="space-y-4">
                @if ($guildId !== null)
                    <div class="min-w-0 rounded border border-amber-700/40 bg-amber-950/20 p-3">
                        <p class="text-xs font-semibold text-stone-400">{{ __('Opponent') }}</p>
                        <p class="mt-1 font-semibold wrap-anywhere text-amber-100">
                            {{ $opponent?->name ?? __('The selected guild is no longer available.') }}
                        </p>
                    </div>
                @endif
                <div class="space-y-2">
                    <label for="war-leader-{{ $this->getId() }}" class="block text-sm text-stone-300">
                        {{ __('Declaring leader') }}
                    </label>
                    @if ($declarers->count() === 1 && $declarers->first()->id === $actingGuildId)
                        <p wire:key="war-leader-prefilled"
                            class="rounded border border-stone-700 bg-stone-950/40 p-3 text-sm wrap-anywhere">
                            <span class="font-semibold text-amber-200">{{ $declarers->first()->leader_name }}</span>
                            <span class="text-stone-300">— {{ $declarers->first()->name }}</span>
                        </p>
                    @else
                        <select id="war-leader-{{ $this->getId() }}" wire:key="war-leader-select"
                            wire:model.live="actingGuildId" autofocus
                            class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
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
                        <label for="war-opponent-{{ $this->getId() }}" class="block text-sm text-stone-300">
                            {{ __('Opponent') }}
                        </label>
                        @if ($opponent)
                            <div class="flex min-w-0 items-center justify-between gap-3 rounded
                                border border-amber-700/40 bg-amber-950/20 p-3">
                                <span class="font-semibold wrap-anywhere text-amber-100">{{ $opponent->name }}</span>
                                <x-forms.primary-button type="button" wire:click="clearOpponent">
                                    {{ __('Change') }}
                                </x-forms.primary-button>
                            </div>
                        @else
                            <input id="war-opponent-{{ $this->getId() }}" type="search" maxlength="100"
                                wire:model.live.debounce.400ms="enemySearch" autocomplete="off"
                                @disabled($actingGuildId < 1)
                                placeholder="{{ __('Search guilds') }}"
                                class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3
                                    disabled:cursor-not-allowed disabled:opacity-50">
                            <p class="text-xs text-stone-400">{{ __('Type a guild name and select a result.') }}</p>
                            @if (trim($enemySearch) !== '' && $actingGuildId > 0)
                                <ul class="theme-scrollbar max-h-48 overflow-y-auto rounded border border-stone-700"
                                    aria-label="{{ __('Search results') }}">
                                    @forelse ($enemies as $enemy)
                                        <li wire:key="war-opponent-{{ $enemy->id }}">
                                            <button type="button" wire:click="selectOpponent({{ $enemy->id }})"
                                                class="min-h-11 w-full px-3 py-2 text-left wrap-anywhere text-amber-200
                                                    hover:bg-stone-800 focus-visible:outline-2
                                                    focus-visible:outline-amber-300">{{ $enemy->name }}</button>
                                        </li>
                                    @empty
                                        <li class="p-3 text-sm text-stone-400">{{ __('No matching guilds.') }}</li>
                                    @endforelse
                                </ul>
                            @endif
                        @endif
                    </div>
                @endif
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="space-y-2 text-sm text-stone-300">{{ __('Duration (days)') }}
                        <select wire:model="days"
                            class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                            @foreach ($durations as $duration)
                                <option value="{{ $duration }}">{{ $duration }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="space-y-2 text-sm text-stone-300">{{ __('Frag limit') }}
                        <select wire:model="frags"
                            class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                            @foreach ($limits as $limit)
                                <option value="{{ $limit }}">{{ $limit }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                @if (config('game-guild-wars.unilateral_enabled'))
                    <label class="flex flex-wrap items-center gap-2 text-sm text-stone-300">
                        <input type="checkbox" wire:model="unilateral">{{ __('Without opponent consent') }}
                        <span>({{ config('game-guild-wars.unilateral_notice_minutes') }}
                            {{ __('minutes notice') }})</span>
                    </label>
                @endif
            </div>
            <p class="text-sm text-amber-200">
                {{ __('Confirm the war conditions? They cannot be edited afterwards.') }}
            </p>
            @if ($errors->any())
                <ul role="alert" aria-live="polite"
                    class="space-y-1 rounded border border-red-700/60 bg-red-950/30 p-3 text-sm text-red-200">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <div class="flex flex-wrap justify-end gap-3">
                <x-forms.primary-button type="button" wire:click="closeModal" wire:loading.attr="disabled">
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
