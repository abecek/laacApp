<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameCharacter;

use App\Application\GameCharacter\Data\PublicGameWorldData;
use App\Application\GameCharacter\Exceptions\CharacterSearchThrottledException;
use App\Application\GameCharacter\Profiles\PublicCharacterConfiguration;
use App\Application\GameCharacter\Profiles\PublicCharacterNameNormalizer;
use App\Application\GameCharacter\Profiles\PublicCharacterSearchRateLimiter;
use App\Application\GameCharacter\Profiles\SearchPublicCharacters;
use App\Application\GameCharacter\PublicGameWorldRegistry;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

final class CharacterSearch extends Component
{
    use WithPagination;

    public string $worldKey = '';

    #[Url(as: 'q')]
    public string $query = '';

    #[Locked]
    public string $submittedWorldKey = '';

    #[Locked]
    public string $submittedQuery = '';

    public ?string $rateLimitMessage = null;

    private PublicGameWorldRegistry $worlds;

    private PublicCharacterConfiguration $configuration;

    private PublicCharacterNameNormalizer $normalizer;

    private PublicCharacterSearchRateLimiter $rateLimiter;

    private SearchPublicCharacters $searchCharacters;

    /** Resolve application services on every Livewire request without serializing them. */
    public function boot(
        PublicGameWorldRegistry $worlds,
        PublicCharacterConfiguration $configuration,
        PublicCharacterNameNormalizer $normalizer,
        PublicCharacterSearchRateLimiter $rateLimiter,
        SearchPublicCharacters $searchCharacters,
    ): void {
        $this->worlds = $worlds;
        $this->configuration = $configuration;
        $this->normalizer = $normalizer;
        $this->rateLimiter = $rateLimiter;
        $this->searchCharacters = $searchCharacters;
    }

    /** Initialize the single-world default while accepting durable search URLs. */
    public function mount(): void
    {
        if ($this->worldKey === '') {
            $this->worldKey = $this->worlds->default()->key;
        }

        if (trim($this->query) !== '') {
            $this->submitSearch();
        }
    }

    /** Validate and rate-limit one intentional search submission. */
    public function submitSearch(): void
    {
        $this->rateLimitMessage = null;
        $publicWorldKeys = array_map(
            static fn (PublicGameWorldData $world): string => $world->key,
            $this->worlds->publicWorlds(),
        );

        $validated = $this->validate([
            'worldKey' => ['required', 'string', 'in:'.implode(',', $publicWorldKeys)],
            'query' => [
                'required',
                'string',
                'min:'.$this->configuration->minimumSearchLength(),
                'max:'.$this->configuration->maximumSearchLength(),
            ],
        ]);

        try {
            $userId = auth()->id();
            $this->rateLimiter->hit(is_int($userId) ? $userId : null, request()->ip());
        } catch (CharacterSearchThrottledException $exception) {
            $this->submittedWorldKey = '';
            $this->submittedQuery = '';
            $this->rateLimitMessage = __('Too many searches. Try again in :seconds seconds.', [
                'seconds' => $exception->retryAfterSeconds,
            ]);

            return;
        }

        $this->submittedWorldKey = (string) $validated['worldKey'];
        $this->submittedQuery = $this->normalizer->normalize((string) $validated['query']);
        $this->resetPage();
    }

    /** Render only a previously validated search so typing does not query the database per keystroke. */
    public function render(): View
    {
        $characters = $this->submittedQuery === ''
            ? null
            : $this->searchCharacters->search(
                $this->submittedWorldKey,
                $this->submittedQuery,
                $this->getPage(),
            );

        return view('livewire.public.game-character.character-search', [
            'characters' => $characters,
            'worldOptions' => $this->worlds->publicWorlds(),
        ]);
    }
}
