<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameCharacter;

use App\Application\GameCharacter\Highscores\ListPublicCharacterHighscores;
use App\Application\GameCharacter\Highscores\PublicHighscoreConfiguration;
use App\Application\GameCharacter\ListPublicVocationGroups;
use App\Application\GameCharacter\Profiles\PublicCharacterConfiguration;
use App\Application\GameCharacter\PublicGameWorldRegistry;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

final class CharacterHighscores extends Component
{
    use WithPagination;

    #[Locked]
    public string $worldKey = '';

    #[Url(as: 'vocation', except: '')]
    public string $vocation = '';

    #[Url(as: 'category', except: '')]
    public string $category = '';

    #[Url(as: 'per_page', except: 50)]
    public int $perPage = 50;

    private PublicGameWorldRegistry $worlds;

    private PublicCharacterConfiguration $configuration;

    private ListPublicCharacterHighscores $highscores;

    private ListPublicVocationGroups $vocations;

    private PublicHighscoreConfiguration $rankingConfiguration;

    public function boot(
        PublicGameWorldRegistry $worlds,
        PublicCharacterConfiguration $configuration,
        ListPublicCharacterHighscores $highscores,
        ListPublicVocationGroups $vocations,
        PublicHighscoreConfiguration $rankingConfiguration,
    ): void {
        $this->worlds = $worlds;
        $this->configuration = $configuration;
        $this->highscores = $highscores;
        $this->vocations = $vocations;
        $this->rankingConfiguration = $rankingConfiguration;
    }

    public function mount(): void
    {
        $this->worldKey = $this->worlds->default()->key;

        if (! request()->query->has('per_page')) {
            $this->perPage = $this->configuration->highscoreResultsPerPage();
        } elseif (! in_array($this->perPage, $this->configuration->highscoreResultsPerPageOptions(), true)) {
            $this->perPage = $this->configuration->highscoreResultsPerPage();
        }

        $this->normalizeVocation();
        $this->normalizeCategory();
    }

    public function updatedCategory(): void
    {
        $this->normalizeCategory();
        $this->resetPage();
    }

    public function updatedVocation(): void
    {
        $this->normalizeVocation();
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, $this->configuration->highscoreResultsPerPageOptions(), true)) {
            $this->perPage = $this->configuration->highscoreResultsPerPage();
        }

        $this->resetPage();
    }

    public function render(): View
    {
        $this->normalizeCategory();
        $maximumPage = (int) ceil($this->rankingConfiguration->maximumResults() / $this->perPage);
        $page = max(1, min($maximumPage, $this->getPage()));
        $vocationOptions = $this->vocations->forWorld($this->worldKey);
        $allowedVocations = array_map(static fn ($vocation): string => $vocation->key, $vocationOptions);
        $vocation = in_array($this->vocation, $allowedVocations, true) ? $this->vocation : null;

        return view('livewire.public.game-character.character-highscores', [
            'characters' => $this->highscores->list(
                $this->worldKey,
                $vocation,
                $this->perPage,
                $page,
                $this->category,
            ),
            'vocationOptions' => $vocationOptions,
            'pageSizeOptions' => $this->configuration->highscoreResultsPerPageOptions(),
            'categoryOptions' => $this->rankingConfiguration->categories(),
            'scoreLabel' => $this->rankingConfiguration->requireCategory($this->category)->label,
        ]);
    }

    private function normalizeCategory(): void
    {
        $keys = array_column($this->rankingConfiguration->categories(), 'key');
        if (! in_array($this->category, $keys, true)) {
            $this->category = $this->rankingConfiguration->defaultCategory();
        }
    }

    private function normalizeVocation(): void
    {
        if ($this->vocation === '') {
            return;
        }

        $allowed = array_map(
            static fn ($vocation): string => $vocation->key,
            $this->vocations->forWorld($this->worldKey),
        );

        if (! in_array($this->vocation, $allowed, true)) {
            $this->vocation = '';
        }
    }
}
