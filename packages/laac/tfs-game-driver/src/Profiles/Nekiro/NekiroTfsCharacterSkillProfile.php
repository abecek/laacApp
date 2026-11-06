<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use Laac\TfsGameDriver\Contracts\TfsCharacterSkillProfileInterface;
use Laac\TfsGameDriver\TfsColumnSkillProfile;

/** Verified Nekiro schema mapping; category names are shared by the TFS package catalog. */
final readonly class NekiroTfsCharacterSkillProfile implements TfsCharacterSkillProfileInterface
{
    private TfsColumnSkillProfile $mapping;

    public function __construct()
    {
        $this->mapping = new TfsColumnSkillProfile([
            'magic_level' => ['maglevel', 'manaspent'],
            'fist' => ['skill_fist', 'skill_fist_tries'],
            'club' => ['skill_club', 'skill_club_tries'],
            'sword' => ['skill_sword', 'skill_sword_tries'],
            'axe' => ['skill_axe', 'skill_axe_tries'],
            'distance' => ['skill_dist', 'skill_dist_tries'],
            'shielding' => ['skill_shielding', 'skill_shielding_tries'],
            'fishing' => ['skill_fishing', 'skill_fishing_tries'],
        ]);
    }

    public function readColumns(): array
    {
        return $this->mapping->readColumns();
    }

    public function skills(object $row): array
    {
        return $this->mapping->skills($row);
    }
}
