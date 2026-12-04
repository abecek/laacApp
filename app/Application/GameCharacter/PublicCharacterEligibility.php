<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\GameCharacter\Data\PublicGameWorldData;
use App\Application\GameCharacter\Deletion\CharacterDeletionGuard;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final readonly class PublicCharacterEligibility
{
    public function __construct(
        private CharacterDeletionGuard $deletions,
        private PublicGameWorldRegistry $worlds,
    ) {}

    /**
     * Publish source-visible ordinary characters independently from account ownership or reconstruction state.
     *
     * @return Builder<GameCharacter>
     */
    public function query(PublicGameWorldData $world): Builder
    {
        return $this->queryForServer($world->serverKey);
    }

    /**
     * Resolve a profile link only when the default public world has a unique match for the outer row's name.
     *
     * @return Builder<GameCharacter>
     *
     * @throws InvalidArgumentException If the default public world configuration is invalid.
     */
    public function getUniqueProfileIdQuery(string $normalizedNameColumn): Builder
    {
        return $this->query($this->worlds->default())
            ->select([])
            ->selectRaw('MAX(game_characters.id)')
            ->whereColumn('game_characters.name_normalized', $normalizedNameColumn)
            ->havingRaw('COUNT(*) = 1');
    }

    /** @return Builder<GameCharacter> */
    public function queryForServer(string $serverKey): Builder
    {
        return $this->deletions->publicQuery(GameCharacter::query()
            ->select('game_characters.*')
            ->where('game_characters.server_key', $serverKey)
            ->where('game_characters.visible', true)
            ->where('game_characters.public_visible', true)
            ->where('game_characters.privileged', false)
            ->whereNull('game_characters.source_missing_at'));
    }
}
