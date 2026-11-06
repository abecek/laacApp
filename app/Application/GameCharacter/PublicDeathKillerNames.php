<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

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
        $names = [];
        foreach ($rows as $row) {
            if ($row->killer_is_player && trim($row->killer_name) !== '') {
                $names[$row->killer_name] = $this->normalizer->normalize($row->killer_name);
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
