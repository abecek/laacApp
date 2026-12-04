<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Deaths;

use App\Application\GameCharacter\Profiles\PublicCharacterNameNormalizer;
use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameCharacter\PublicGameWorldRegistry;
use App\Application\GameDriver\GameDriverConfiguration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use stdClass;

final readonly class PublicDeathKillerNames
{
    public function __construct(
        private PublicGameWorldRegistry $worlds,
        private PublicCharacterEligibility $eligibility,
        private PublicCharacterNameNormalizer $normalizer,
        private GameDriverConfiguration $driver,
    ) {}

    /**
     * Resolve only unambiguous current public names; never return unresolved source names.
     *
     * @param  Collection<int, stdClass>  $rows
     * @return array<string, string>
     *
     * @throws QueryException When the local character projection cannot be read.
     */
    public function forRows(Collection $rows): array
    {
        return $this->forNames($rows->filter(fn (stdClass $row): bool => (bool) $row->killer_is_player)
            ->map(fn (stdClass $row): string => $row->killer_name)->values()->all());
    }

    /**
     * Resolve historical player names for public death and war-kill links in one scoped query.
     *
     * @param  list<string>  $sourceNames
     * @return array<string, string>
     *
     * @throws QueryException When the local character projection cannot be read.
     */
    public function forNames(array $sourceNames): array
    {
        $names = [];
        foreach ($sourceNames as $name) {
            if (trim($name) !== '') {
                $names[$name] = $this->normalizer->normalize($name);
            }
        }
        if ($names === []) {
            return [];
        }

        $matched = $this->eligibility->query($this->worlds->default())
            ->where('game_characters.driver_key', $this->driver->activeDriverKey())
            ->where('game_characters.driver_profile', $this->driver->profile())
            ->whereIn('game_characters.name_normalized', array_values(array_unique($names)))
            ->whereNotExists(function (Builder $query): void {
                $query->selectRaw('1')->from('game_characters as other')
                    ->whereColumn('other.server_key', 'game_characters.server_key')
                    ->whereColumn('other.driver_key', 'game_characters.driver_key')
                    ->whereColumn('other.driver_profile', 'game_characters.driver_profile')
                    ->whereColumn('other.name_normalized', 'game_characters.name_normalized')
                    ->whereColumn('other.id', '<>', 'game_characters.id');
            })
            ->pluck('name', 'name_normalized');

        $public = [];
        foreach ($names as $source => $normalized) {
            $name = $matched->get($normalized);
            if ($name !== null) {
                $public[$source] = $name;
            }
        }

        return $public;
    }
}
