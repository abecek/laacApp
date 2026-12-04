<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Profiles;

use App\Application\GameCharacter\Data\PublicCharacterData;
use App\Application\GameCharacter\Data\PublicGameWorldData;
use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameCharacter\PublicGameWorldRegistry;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

final readonly class SearchPublicCharacters
{
    public function __construct(
        private PublicGameWorldRegistry $worlds,
        private PublicCharacterConfiguration $configuration,
        private PublicCharacterNameNormalizer $normalizer,
        private PublicCharacterEligibility $eligibility,
    ) {}

    /**
     * Search one world by an indexed literal prefix without exposing ownership records.
     *
     * @return LengthAwarePaginator<int, PublicCharacterData>
     */
    public function search(string $worldKey, string $query, int $page): LengthAwarePaginator
    {
        $world = $this->worlds->requirePublic($worldKey);
        $normalized = $this->normalizer->normalize($query);
        $length = mb_strlen($normalized);

        if ($length < $this->configuration->minimumSearchLength()
            || $length > $this->configuration->maximumSearchLength()
            || $page < 1
        ) {
            throw new InvalidArgumentException('The character search parameters are invalid.');
        }

        $characters = $this->eligibility->query($world)
            // The SQL expression is fixed; only the bound LIKE pattern contains visitor input.
            ->whereRaw(
                "game_characters.name_normalized LIKE ? ESCAPE '!'",
                [$this->normalizer->escapedPrefix($normalized)],
            )
            ->orderBy('game_characters.name_normalized')
            ->orderBy('game_characters.external_character_id')
            ->paginate($this->configuration->resultsPerPage(), ['*'], 'page', $page);

        return $characters->through(
            fn (GameCharacter $character): PublicCharacterData => $this->data($character, $world),
        );
    }

    private function data(GameCharacter $character, PublicGameWorldData $world): PublicCharacterData
    {
        return new PublicCharacterData(
            $world->key,
            $world->name,
            $character->name,
            $character->level,
            (string) $character->experience,
            $character->vocation_key,
            $character->vocation_name,
            $character->sex_key,
            $character->last_login_at,
            $character->last_logout_at,
        );
    }
}
