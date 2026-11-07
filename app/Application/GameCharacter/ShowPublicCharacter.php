<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\GameBan\ReadPublicGameBan;
use App\Application\GameCharacter\Data\PublicCharacterData;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Throwable;

final readonly class ShowPublicCharacter
{
    public function __construct(
        private PublicGameWorldRegistry $worlds,
        private PublicCharacterNameNormalizer $normalizer,
        private PublicCharacterEligibility $eligibility,
        private ReadPublicOnlineSnapshot $online,
        private ReadPublicCharacterDeaths $deaths,
        private ReadPublicCharacterSkills $skills,
        private ReadPublicGameBan $bans,
    ) {}

    /** Find one eligible character without revealing why another source row is unavailable.
     * @throws Throwable
     */
    public function find(string $characterName): PublicCharacterData
    {
        // The current public route is intentionally single-world. Multi-world routing must resolve an explicit world.
        $world = $this->worlds->default();

        $normalized = $this->normalizer->normalize($characterName);

        if ($normalized === '' || mb_strlen($normalized) > 255) {
            throw (new ModelNotFoundException)->setModel(GameCharacter::class, [$characterName]);
        }

        $characters = $this->eligibility->query($world)
            ->where('game_characters.name_normalized', $normalized)
            ->orderBy('game_characters.external_character_id')
            ->limit(2)
            ->get();

        if ($characters->count() !== 1) {
            throw (new ModelNotFoundException)->setModel(GameCharacter::class, [$characterName]);
        }

        /** @var GameCharacter $character */
        $character = $characters->firstOrFail();

        return new PublicCharacterData(
            $world->key,
            $world->name,
            $character->name,
            $character->level,
            (string) $character->experience,
            $character->vocation_key,
            $character->vocation_name,
            $character->sex_key,
            $character->last_login_at,
            $character->last_logout_at,
            $this->online->status($character->external_character_id),
            $this->deaths->forCharacter($character->external_character_id),
            $this->skills->forCharacter($character),
            $this->bans->forCharacter($character),
        );
    }
}
