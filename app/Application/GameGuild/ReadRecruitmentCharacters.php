<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\QueryException;

final readonly class ReadRecruitmentCharacters
{
    public function __construct(
        private GuildConfiguration $configuration,
        private PublicCharacterEligibility $publicCharacters,
    ) {}

    /**
     * Resolve names for an already-authorized private page; only uniquely public characters receive profile links.
     *
     * @param  list<string>  $characterIds
     * @return array<array-key, array{name: string, url: string|null}>
     *
     * @throws QueryException If scoped local character projections cannot be read.
     */
    public function forIds(array $characterIds): array
    {
        $scope = $this->configuration->scope();
        $characters = GameCharacter::query()->where($scope)->whereNull('source_missing_at')
            ->whereIn('external_character_id', $characterIds)
            ->get(['external_character_id', 'name', 'name_normalized']);
        $public = $this->publicCharacters->queryForServer($scope['server_key'])
            ->whereIn('name_normalized', $characters->pluck('name_normalized'))
            ->get(['game_characters.*'])->groupBy('name_normalized');
        $result = [];
        foreach ($characters as $character) {
            $matches = $public->get($character->name_normalized);
            $match = $matches !== null && $matches->count() === 1 ? $matches->first() : null;
            $result[$character->external_character_id] = ['name' => $character->name,
                'url' => $this->profileUrl($character, $match)];
        }

        return $result;
    }

    /** Do not link hidden, ambiguous, cross-profile or reserved-route names to an unrelated public page. */
    private function profileUrl(GameCharacter $character, ?GameCharacter $match): ?string
    {
        $scope = $this->configuration->scope();
        if ($match === null || $match->external_character_id !== $character->external_character_id
            || $match->driver_key !== $scope['driver_key'] || $match->driver_profile !== $scope['driver_profile']
            || str_contains($character->name, '/')
            || in_array($character->name_normalized, ['online', 'deaths'], true)) {
            return null;
        }

        return public_route('characters.show', ['characterName' => $character->name]);
    }
}
