<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

use Carbon\CarbonInterface;

/**
 * Expose only game-owned character fields approved for public rendering.
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList")
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
 */
final readonly class PublicCharacterData
{
    /**
     * @param  list<PublicCharacterDeathData>|null  $recentDeaths
     * @param  list<PublicCharacterSkillData>  $skills
     */
    public function __construct(
        public string $worldKey,
        public string $worldName,
        public string $name,
        public int $level,
        public string $experience,
        public string $vocationKey,
        public ?string $vocationName,
        public string $sexKey,
        public ?CarbonInterface $lastLoginAt,
        public ?CarbonInterface $lastLogoutAt,
        public ?bool $online = null,
        public ?array $recentDeaths = null,
        public array $skills = [],
        public bool $gameAccountBanned = false,
    ) {}
}
