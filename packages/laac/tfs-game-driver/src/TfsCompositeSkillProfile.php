<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use Laac\TfsGameDriver\Contracts\TfsCharacterSkillProfileInterface;

/** Extend a standard profile with custom skill adapters without copying its mapping. */
final readonly class TfsCompositeSkillProfile implements TfsCharacterSkillProfileInterface
{
    /** @param list<TfsCharacterSkillProfileInterface> $profiles */
    public function __construct(private array $profiles) {}

    public function readColumns(): array
    {
        $columns = [];
        foreach ($this->profiles as $profile) {
            $columns = [...$columns, ...$profile->readColumns()];
        }

        return array_values(array_unique($columns));
    }

    /** Duplicate skill keys are rejected by the canonical batch validator before staging. */
    public function skills(object $row): array
    {
        $skills = [];
        foreach ($this->profiles as $profile) {
            $skills = [...$skills, ...$profile->skills($row)];
        }

        return $skills;
    }
}
