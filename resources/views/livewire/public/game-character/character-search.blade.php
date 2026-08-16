@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Application\GameCharacter\Data\PublicCharacterData>|null $characters */
    /** @var list<\App\Application\GameCharacter\Data\PublicGameWorldData> $worldOptions */
@endphp

<div class="mt-6 space-y-6">
    <form class="rounded border border-stone-700 bg-stone-900/80 p-5" wire:submit="submitSearch" novalidate>
        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
            <div>
                <label class="block text-sm font-semibold text-stone-200" for="character-search-query">
                    {{ __('Character name') }}
                </label>
                <input
                    id="character-search-query"
                    class="mt-2 w-full rounded border border-stone-600 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none focus:border-amber-300"
                    type="search"
                    wire:model="query"
                    maxlength="64"
                    autocomplete="off"
                    placeholder="{{ __('Enter at least two characters') }}"
                >
                @error('query')
                    <p class="mt-2 text-sm text-red-300">{{ $message }}</p>
                @enderror
            </div>

            <button
                class="rounded bg-amber-300 px-5 py-2 font-semibold text-stone-950 hover:bg-amber-200"
                type="submit"
            >
                {{ __('Search') }}
            </button>
        </div>

        @if (count($worldOptions) > 1)
            <div class="mt-4 max-w-sm">
                <label class="block text-sm font-semibold text-stone-200" for="character-search-world">
                    {{ __('World') }}
                </label>
                <select
                    id="character-search-world"
                    class="mt-2 w-full rounded border border-stone-600 bg-stone-950 px-3 py-2 text-stone-100"
                    wire:model="worldKey"
                >
                    @foreach ($worldOptions as $world)
                        <option value="{{ $world->key }}">{{ $world->name }}</option>
                    @endforeach
                </select>
                @error('worldKey')
                    <p class="mt-2 text-sm text-red-300">{{ $message }}</p>
                @enderror
            </div>
        @endif
    </form>

    @if ($rateLimitMessage !== null)
        <div class="rounded border border-amber-500/60 bg-amber-950/40 p-4 text-sm text-amber-100" role="alert">
            {{ $rateLimitMessage }}
        </div>
    @endif

    @if ($characters !== null)
        <div id="character-search-results" class="relative scroll-mt-24">
            <div class="space-y-3">
                @forelse ($characters as $character)
                    <a
                        class="grid gap-2 rounded border border-stone-700 bg-stone-900/80 p-4 hover:border-amber-300
                            sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                        href="{{ public_route('characters.show', [
                            'characterName' => $character->name,
                        ]) }}"
                        wire:key="character-{{ $character->worldKey }}-{{ $character->name }}"
                    >
                        <span>
                            <span class="block font-semibold text-stone-100">{{ $character->name }}</span>
                            @if (count($worldOptions) > 1)
                                <span class="mt-1 block text-xs text-stone-400">{{ $character->worldName }}</span>
                            @endif
                        </span>
                        <span class="text-sm text-stone-300">{{ __('Level :level', ['level' => $character->level]) }}</span>
                    </a>
                @empty
                    @include('themes.main.partials.content.empty-state', [
                        'message' => __('No publicly available characters matched this search.'),
                    ])
                @endforelse
            </div>

            @if ($characters->hasPages())
                <div class="mt-6">
                    {{ $characters->links('themes.main.pagination.livewire', ['scrollTo' => '#character-search-results']) }}
                </div>
            @endif

            @include('themes.main.partials.content.list-loading')
        </div>
    @endif
</div>
