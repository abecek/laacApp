<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Profiles;

use App\Application\GameCharacter\Data\PublicCharacterSkillData;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\GameHighscoreRegistry;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;

final readonly class ReadPublicCharacterSkills
{
    public function __construct(
        private GameDriverConfiguration $driver,
        private GameHighscoreRegistry $catalog,
        private DatabaseManager $database,
    ) {}

    /**
     * Read only observed skills from the active profile's local projection, in catalog order.
     *
     * @return list<PublicCharacterSkillData>
     *
     * @throws QueryException When the local skill projection cannot be read.
     */
    public function forCharacter(GameCharacter $character): array
    {
        $driver = $this->driver->activeDriverKey();
        $profile = $this->driver->profile();
        if ($character->driver_key !== $driver || $character->driver_profile !== $profile) {
            return [];
        }

        $categories = array_filter(
            $this->catalog->categories($driver, $profile),
            static fn ($category): bool => $category->key !== 'level',
        );
        if ($categories === []) {
            return [];
        }

        $values = $this->database->connection('app')->table('game_character_skills')
            ->where('game_character_id', $character->id)
            ->whereIn('skill_key', array_column($categories, 'key'))
            ->pluck('value', 'skill_key');

        $skills = [];
        foreach ($categories as $category) {
            $value = $values->get($category->key);
            if ($value !== null) {
                $skills[] = new PublicCharacterSkillData($category->label, (int) $value);
            }
        }

        return $skills;
    }
}
