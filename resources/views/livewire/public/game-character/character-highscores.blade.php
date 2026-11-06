@php
    /**
     * @var \Illuminate\Pagination\LengthAwarePaginator<
     *     int,
     *     \App\Application\GameCharacter\Data\PublicCharacterHighscoreEntryData
     * > $characters
     */
    /** @var list<\App\Application\GameCharacter\Data\PublicVocationGroupData> $vocationOptions */
    /** @var list<int> $pageSizeOptions */
@endphp

<div id="character-highscores" class="mt-6 space-y-6 scroll-mt-24">
    <div class="grid gap-4 rounded border border-stone-700 bg-stone-900/80 p-5 sm:grid-cols-3">
        <div>
            <label class="block text-sm font-semibold text-stone-200" for="highscores-category">
                {{ __('Category') }}
            </label>
            <select
                id="highscores-category"
                class="mt-2 w-full rounded border border-stone-600 bg-stone-950 px-3 py-2 text-stone-100"
                wire:model.live="category"
            >
                @foreach ($categoryOptions as $categoryOption)
                    <option value="{{ $categoryOption->key }}">{{ __($categoryOption->label) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-semibold text-stone-200" for="highscores-vocation">
                {{ __('Vocation') }}
            </label>
            <select
                id="highscores-vocation"
                class="mt-2 w-full rounded border border-stone-600 bg-stone-950 px-3 py-2 text-stone-100"
                wire:model.live="vocation"
            >
                <option value="">{{ __('All vocations') }}</option>
                @foreach ($vocationOptions as $vocation)
                    <option value="{{ $vocation->key }}">{{ $vocation->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-semibold text-stone-200" for="highscores-page-size">
                {{ __('Results per page') }}
            </label>
            <select
                id="highscores-page-size"
                class="mt-2 w-full rounded border border-stone-600 bg-stone-950 px-3 py-2 text-stone-100"
                wire:model.live.number="perPage"
            >
                @foreach ($pageSizeOptions as $pageSize)
                    <option value="{{ $pageSize }}">{{ $pageSize }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="overflow-x-auto rounded border border-stone-700 bg-stone-900/80">
        <table class="min-w-full divide-y divide-stone-700 text-left text-sm">
            <thead class="bg-stone-950/60 text-xs uppercase tracking-wide text-stone-400">
                <tr>
                    <th class="px-4 py-3" scope="col">{{ __('Position') }}</th>
                    <th class="px-4 py-3" scope="col">{{ __('Character') }}</th>
                    <th class="px-4 py-3" scope="col">{{ __('Vocation') }}</th>
                    <th class="px-4 py-3 text-right" scope="col">{{ __($scoreLabel) }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-800 text-stone-200">
                @forelse ($characters as $character)
                    <tr wire:key="highscore-{{ $character->position }}-{{ $character->name }}">
                        <td class="px-4 py-3 text-stone-400">{{ $character->position }}</td>
                        <td class="px-4 py-3 font-semibold">
                            <a class="hover:text-amber-300" href="{{ public_route('characters.show', [
                                'characterName' => $character->name,
                            ]) }}">
                                {{ $character->name }}
                            </a>
                        </td>
                        <td class="px-4 py-3">{{ $character->vocationName ?? __('Unknown') }}</td>
                        <td class="px-4 py-3 text-right font-semibold">{{ $character->score }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="px-4 py-8 text-center text-stone-400" colspan="4">
                            {{ __('No publicly available characters matched these filters.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($characters->hasPages())
        {{ $characters->links('themes.main.pagination.livewire', ['scrollTo' => '#character-highscores']) }}
    @endif

    @include('themes.main.partials.content.list-loading')
</div>
