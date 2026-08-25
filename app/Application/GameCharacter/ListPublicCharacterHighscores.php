<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\GameCharacter\Data\PublicCharacterHighscoreEntryData;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

final readonly class ListPublicCharacterHighscores
{
    public function __construct(
        private PublicGameWorldRegistry $worlds,
        private PublicCharacterConfiguration $configuration,
        private PublicCharacterEligibility $eligibility,
    ) {}

    /** @return LengthAwarePaginator<int, PublicCharacterHighscoreEntryData> */
    public function list(string $worldKey, ?string $vocationGroupKey, int $perPage, int $page): LengthAwarePaginator
    {
        if ($page < 1 || ! in_array($perPage, $this->configuration->highscoreResultsPerPageOptions(), true)) {
            throw new InvalidArgumentException('The highscore pagination parameters are invalid.');
        }

        if ($vocationGroupKey !== null
            && preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $vocationGroupKey) !== 1
        ) {
            throw new InvalidArgumentException('The highscore vocation group is invalid.');
        }

        $world = $this->worlds->requirePublic($worldKey);
        $characters = $this->eligibility->query($world)
            ->when(
                $vocationGroupKey !== null,
                fn ($query) => $query->where('game_characters.vocation_group_key', $vocationGroupKey),
            )
            ->orderByDesc('game_characters.level')
            ->orderByDesc('game_characters.experience')
            ->orderBy('game_characters.name_normalized')
            ->orderBy('game_characters.external_character_id')
            ->paginate($perPage, ['*'], 'page', $page);
        $position = ($page - 1) * $perPage;

        return $characters->through(
            static function (GameCharacter $character) use (&$position): PublicCharacterHighscoreEntryData {
                $position++;

                return new PublicCharacterHighscoreEntryData(
                    $position,
                    $character->name,
                    $character->level,
                    $character->vocation_name,
                );
            },
        );
    }
}
