<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\GameCharacter\Data\PublicVocationGroupData;

final readonly class ListPublicVocationGroups
{
    public function __construct(
        private PublicGameWorldRegistry $worlds,
        private PublicCharacterEligibility $eligibility,
    ) {}

    /** @return list<PublicVocationGroupData> */
    public function forWorld(string $worldKey): array
    {
        $world = $this->worlds->requirePublic($worldKey);

        return $this->eligibility->query($world)
            ->whereNotNull('game_characters.vocation_group_key')
            ->whereNotNull('game_characters.vocation_group_name')
            ->select(['game_characters.vocation_group_key', 'game_characters.vocation_group_name'])
            ->distinct()
            ->orderBy('game_characters.vocation_group_name')
            ->orderBy('game_characters.vocation_group_key')
            ->get()
            ->map(static fn (object $row): PublicVocationGroupData => new PublicVocationGroupData(
                (string) $row->vocation_group_key,
                (string) $row->vocation_group_name,
            ))
            ->all();
    }
}
