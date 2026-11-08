<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\GameCharacter\Data\PublicGameWorldData;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\Eloquent\Builder;

final readonly class PublicCharacterEligibility
{
    public function __construct(private CharacterDeletionGuard $deletions) {}

    /**
     * Publish source-visible ordinary characters independently from account ownership or reconstruction state.
     *
     * @return Builder<GameCharacter>
     */
    public function query(PublicGameWorldData $world): Builder
    {
        return $this->queryForServer($world->serverKey);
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
