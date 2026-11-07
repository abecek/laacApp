<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

use DateTimeImmutable;

/**
 * @SuppressWarnings("PHPMD.ExcessiveParameterList")
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
 */
final readonly class GameCharacterData
{
    /**
     * Null skills mean not observed; an empty list explicitly clears a previously published skill set.
     *
     * @param  list<GameCharacterSkillData>|null  $skills
     */
    public function __construct(
        public string $externalCharacterId,
        public string $externalAccountId,
        public string $name,
        public int $level,
        public string $experience,
        public string $vocationKey,
        public string $sexKey,
        public bool $visible,
        public bool $privileged = false,
        public ?DateTimeImmutable $lastLoginAt = null,
        public ?DateTimeImmutable $lastLogoutAt = null,
        public ?string $vocationName = null,
        public ?string $vocationGroupKey = null,
        public ?string $vocationGroupName = null,
        public ?array $skills = null,
        public bool $defaultPublicVisible = true,
    ) {}
}
