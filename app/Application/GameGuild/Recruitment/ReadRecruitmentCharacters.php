<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameGuild\GuildConfiguration;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuildMembership;
use Illuminate\Database\Eloquent\Collection;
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

    /**
     * Group already-authorized owned characters by current scoped guild, preserving alphabetical character order.
     *
     * @param  Collection<int, GameCharacter>  $characters
     * @return array<array-key, list<array{name: string, url: string|null, id: int, external_id: string}>>
     *
     * @throws QueryException If current memberships or public profile eligibility cannot be read.
     */
    public function byGuild(Collection $characters): array
    {
        $ids = $characters->pluck('external_character_id')->all();
        $memberships = GameGuildMembership::query()->where($this->configuration->scope())
            ->whereNull('source_missing_at')->whereIn('character_id', $ids)->pluck('guild_id', 'character_id');
        $labels = $this->forIds($ids);
        $groups = [];
        foreach ($characters as $character) {
            $guildId = $memberships->get($character->external_character_id);
            if ($guildId !== null && isset($labels[$character->external_character_id])) {
                $groups[$guildId][] = [...$labels[$character->external_character_id],
                    'id' => $character->id, 'external_id' => $character->external_character_id];
            }
        }

        return $groups;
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
