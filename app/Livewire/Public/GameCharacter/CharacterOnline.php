<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameCharacter;

use App\Application\GameCharacter\ReadPublicOnlineSnapshot;
use App\Application\GameDriver\GameOnlineConfiguration;
use Illuminate\Contracts\View\View;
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

    public function boot(GameOnlineConfiguration $configuration, ReadPublicOnlineSnapshot $snapshot): void
    {
        $this->configuration = $configuration;
        $this->snapshot = $snapshot;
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

    public function render(): View
    {
        if (! in_array($this->perPage, $this->configuration->pageSizeOptions(), true)) {
            $this->perPage = $this->configuration->resultsPerPage();
        }

        return view('livewire.public.game-character.character-online', [
            'snapshot' => $this->snapshot->list($this->perPage, max(1, $this->getPage())),
            'pageSizeOptions' => $this->configuration->pageSizeOptions(),
        ]);
    }
}
