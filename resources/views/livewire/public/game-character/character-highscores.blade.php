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
    <div class="laac-panel grid gap-4 p-5 sm:grid-cols-3">
        <div>
            <label class="laac-field-label block text-sm" for="highscores-category">
                {{ __('Category') }}
            </label>
            <select
                id="highscores-category"
                class="laac-field mt-2 w-full"
                wire:model.live="category"
            >
                @foreach ($categoryOptions as $categoryOption)
                    <option value="{{ $categoryOption->key }}">{{ __($categoryOption->label) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="laac-field-label block text-sm" for="highscores-vocation">
                {{ __('Vocation') }}
            </label>
            <select
                id="highscores-vocation"
                class="laac-field mt-2 w-full"
                wire:model.live="vocation"
            >
                <option value="">{{ __('All vocations') }}</option>
                @foreach ($vocationOptions as $vocation)
                    <option value="{{ $vocation->key }}">{{ $vocation->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="laac-field-label block text-sm" for="highscores-page-size">
                {{ __('Results per page') }}
            </label>
            <select
                id="highscores-page-size"
                class="laac-field mt-2 w-full"
                wire:model.live.number="perPage"
            >
                @foreach ($pageSizeOptions as $pageSize)
                    <option value="{{ $pageSize }}">{{ $pageSize }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="laac-table-frame theme-scrollbar">
        <table class="laac-table min-w-full divide-y divide-laac-border text-left text-sm">
            <thead class="text-xs uppercase tracking-wide">
                <tr>
                    <th scope="col">{{ __('Position') }}</th>
                    <th scope="col">{{ __('Character') }}</th>
                    <th scope="col">{{ __('Vocation') }}</th>
                    <th class="text-right" scope="col">{{ __($scoreLabel) }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-laac-border-soft text-laac-strong">
                @forelse ($characters as $character)
                    <tr wire:key="highscore-{{ $character->position }}-{{ $character->name }}">
                        <td class="text-laac-muted">{{ $character->position }}</td>
                        <td class="font-semibold">
                            <a class="hover:text-laac-accent" href="{{ public_route('characters.show', [
                                'characterName' => $character->name,
                            ]) }}">
                                {{ $character->name }}
                            </a>
                        </td>
                        <td>{{ $character->vocationName ?? __('Unknown') }}</td>
                        <td class="text-right font-semibold">{{ $character->score }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="px-4 py-8 text-center text-laac-muted" colspan="4">
                            {{ __('No publicly available characters matched these filters.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($characters->hasPages())
        {{ $characters->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#character-highscores']) }}
    @endif

    @include(public_theme_view('partials.content.list-loading'))
</div>
