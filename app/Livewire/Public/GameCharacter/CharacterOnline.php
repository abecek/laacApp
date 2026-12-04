<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameCharacter;

use App\Application\GameCharacter\Online\PublicOnlineHistory;
use App\Application\GameCharacter\Online\ReadPublicOnlineSnapshot;
use App\Application\GameDriver\GameOnlineConfiguration;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

final class CharacterOnline extends Component
{
    use WithPagination;

    #[Url(as: 'per_page', except: 50)]
    public int $perPage = 50;

    private GameOnlineConfiguration $configuration;

    private ReadPublicOnlineSnapshot $snapshot;

    private PublicOnlineHistory $history;

    public function boot(
        GameOnlineConfiguration $configuration,
        ReadPublicOnlineSnapshot $snapshot,
        PublicOnlineHistory $history,
    ): void {
        $this->configuration = $configuration;
        $this->snapshot = $snapshot;
        $this->history = $history;
    }

    public function mount(): void
    {
        if (! request()->query->has('per_page')) {
            $this->perPage = $this->configuration->resultsPerPage();
        }
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    /**
     * Render chart and membership together so the warning stays above both after pagination.
     *
     * @throws InvalidArgumentException If the online display configuration is invalid.
     * @throws QueryException If the local online data cannot be read.
     */
    public function render(): View
    {
        if (! in_array($this->perPage, $this->configuration->pageSizeOptions(), true)) {
            $this->perPage = $this->configuration->resultsPerPage();
        }

        return view('livewire.public.game-character.character-online', [
            'snapshot' => $this->snapshot->list($this->perPage, max(1, $this->getPage())),
            'onlineChart' => $this->history->chart(),
            'pageSizeOptions' => $this->configuration->pageSizeOptions(),
        ]);
    }
}
