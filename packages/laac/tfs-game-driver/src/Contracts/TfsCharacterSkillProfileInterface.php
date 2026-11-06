<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameDriver\Data\GameCharacterSkillData;

/** A profile owns source schema semantics; the bulk reader depends only on this contract. */
interface TfsCharacterSkillProfileInterface
{
    /** @return list<string> */
    public function readColumns(): array;

    /** @return list<GameCharacterSkillData> */
    public function skills(object $row): array;
}
