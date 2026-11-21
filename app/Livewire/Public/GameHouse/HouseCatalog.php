<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameHouse;

use App\Application\GameHouse\HouseConfiguration;
use App\Application\GameHouse\HouseQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

final class HouseCatalog extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $town = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $state = '';

    #[Url]
    public string $sort = 'name';

    #[Url(as: 'per_page')]
    public int $perPage = 25;

    // Draft filters do not alter the published URL/results when only the listing controls change.
    public string $searchDraft = '';

    public string $townDraft = '';

    public string $typeDraft = '';

    public string $stateDraft = '';

    /** @throws InvalidArgumentException If the default page size is outside its allowed range. */
    public function mount(HouseConfiguration $configuration): void
    {
        if (! request()->has('per_page')) {
            $this->perPage = $configuration->getIntegerConfigValue('per_page', 100);
        }
        $this->searchDraft = $this->search;
        $this->townDraft = $this->town;
        $this->typeDraft = $this->type;
        $this->stateDraft = $this->state;
    }

    /**
     * Submit filters explicitly instead of performing a database request for each typed character.
     *
     * @throws ValidationException If submitted filters are malformed.
     */
    public function applyFilters(): void
    {
        $this->validate(['searchDraft' => 'string|max:64', 'townDraft' => ['nullable', 'regex:/^[0-9]{1,20}$/D'],
            'typeDraft' => 'nullable|in:house,guild_house', 'stateDraft' => 'nullable|in:free,owned,auction'], [],
            ['searchDraft' => __('House name'), 'townDraft' => __('Town'),
                'typeDraft' => __('Type'), 'stateDraft' => __('Status')]);
        $this->search = $this->searchDraft;
        $this->town = $this->townDraft;
        $this->type = $this->typeDraft;
        $this->state = $this->stateDraft;
        $this->resetPage();
    }

    /** Clear applied and draft filters together without changing the listing's sort or page size. */
    public function resetFilters(): void
    {
        $this->reset('search', 'town', 'type', 'state', 'searchDraft', 'townDraft', 'typeDraft', 'stateDraft');
        $this->resetValidation(['searchDraft', 'townDraft', 'typeDraft', 'stateDraft']);
        $this->resetPage();
    }

    /**
     * Sorting is a listing control: apply immediately and start from the first page.
     *
     * @throws ValidationException If a forged update supplies an unsupported sort order.
     */
    public function updatedSort(): void
    {
        $this->validateOnly('sort', ['sort' => 'in:name,size_asc,size_desc,price_asc,price_desc,rent_asc,rent_desc']);
        $this->resetPage();
    }

    /**
     * Page-size changes must not leave the user on an empty, previously valid later page.
     *
     * @throws ValidationException If a forged update supplies a page size outside the safety bounds.
     */
    public function updatedPerPage(): void
    {
        $this->validateOnly('perPage', ['perPage' => 'integer|min:1|max:100']);
        $this->resetPage();
    }

    /** @throws QueryException If the local house catalog is unavailable. */
    public function render(HouseConfiguration $configuration, HouseQueries $queries): View
    {
        abort_unless($configuration->isEnabled(), 404);

        return view('livewire.public.game-house.house-catalog', [
            'houses' => $queries->getPage(
                $this->search,
                $this->town,
                $this->type,
                $this->state,
                $this->sort,
                $this->perPage,
                $this->getPage(),
            ),
            'towns' => $queries->getTowns(),
            'presentation' => $queries,
        ]);
    }
}
