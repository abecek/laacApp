@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Application\GameCharacter\Data\PublicCharacterData>|null $characters */
    /** @var list<\App\Application\GameCharacter\Data\PublicGameWorldData> $worldOptions */
@endphp

<div class="mt-6 space-y-6">
    <form class="laac-panel p-5" wire:submit="submitSearch" novalidate>
        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
            <div>
                <label class="laac-field-label block text-sm" for="character-search-query">
                    {{ __('Character name') }}
                </label>
                <input
                    id="character-search-query"
                    class="laac-field mt-2 w-full"
                    type="search"
                    wire:model="query"
                    maxlength="64"
                    autocomplete="off"
                    placeholder="{{ __('Enter at least two characters') }}"
                >
                @error('query')
                    <p class="laac-field-error mt-2">{{ $message }}</p>
                @enderror
            </div>

            <button
                class="laac-button"
                type="submit"
            >
                {{ __('Search') }}
            </button>
        </div>

        @if (count($worldOptions) > 1)
            <div class="mt-4 max-w-sm">
                <label class="laac-field-label block text-sm" for="character-search-world">
                    {{ __('World') }}
                </label>
                <select
                    id="character-search-world"
                    class="laac-field mt-2 w-full"
                    wire:model="worldKey"
                >
                    @foreach ($worldOptions as $world)
                        <option value="{{ $world->key }}">{{ $world->name }}</option>
                    @endforeach
                </select>
                @error('worldKey')
                    <p class="laac-field-error mt-2">{{ $message }}</p>
                @enderror
            </div>
        @endif
    </form>

    @if ($rateLimitMessage !== null)
        <div class="laac-feedback laac-state-warning text-sm" role="alert">
            {{ $rateLimitMessage }}
        </div>
    @endif

    @if ($characters !== null)
        <div id="character-search-results" class="relative scroll-mt-24">
            <div class="space-y-3">
                @forelse ($characters as $character)
                    <a
                        class="grid gap-2 rounded border border-laac-border bg-laac-surface/80 p-4 hover:border-laac-accent
                            sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                        href="{{ public_route('characters.show', [
                            'characterName' => $character->name,
                        ]) }}"
                        wire:key="character-{{ $character->worldKey }}-{{ $character->name }}"
                    >
                        <span>
                            <span class="block font-semibold text-laac-text">{{ $character->name }}</span>
                            @if (count($worldOptions) > 1)
                                <span class="mt-1 block text-xs text-laac-muted">{{ $character->worldName }}</span>
                            @endif
                        </span>
                        <span class="text-sm text-laac-body">{{ __('Level :level', ['level' => $character->level]) }}</span>
                    </a>
                @empty
                    @include(public_theme_view('partials.content.empty-state'), [
                        'message' => __('No publicly available characters matched this search.'),
                    ])
                @endforelse
            </div>

            @if ($characters->hasPages())
                <div class="mt-6">
                    {{ $characters->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#character-search-results']) }}
                </div>
            @endif

            @include(public_theme_view('partials.content.list-loading'))
        </div>
    @endif
</div>
