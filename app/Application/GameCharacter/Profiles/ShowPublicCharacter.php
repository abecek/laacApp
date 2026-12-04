<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Profiles;

use App\Application\GameBan\ReadPublicGameBan;
use App\Application\GameCharacter\Data\PublicCharacterData;
use App\Application\GameCharacter\Deaths\ReadPublicCharacterDeaths;
use App\Application\GameCharacter\Images\ReadCharacterImages;
use App\Application\GameCharacter\Online\ReadPublicOnlineSnapshot;
use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameCharacter\PublicGameWorldRegistry;
use App\Application\GameGuild\ReadCharacterGuild;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use PDOException;
use Throwable;

/**
 * Compose bounded, local profile projections; exception imports keep each read failure explicit.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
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
        private ReadCharacterImages $images,
        private ReadCharacterGuild $guilds,
    ) {}

    /**
     * Find one eligible character without revealing why another source row is unavailable.
     *
     * @throws ModelNotFoundException If no unique public character matches the supplied name.
     * @throws InvalidArgumentException If configured world or projection limits are invalid.
     * @throws QueryException If a local character, skill, image or snapshot projection cannot be read.
     * @throws PDOException If the online-status read transaction cannot begin, commit or roll back.
     * @throws Throwable If the online-status reader propagates a transaction lifecycle failure.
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
        $images = $this->images->forCharacter($character);
        $guild = $this->guilds->forCharacter($character);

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
            isset($images['avatar']) ? route('character-images.show', ['image' => $images['avatar']->id]) : null,
            isset($images['background'])
                ? route('character-images.show', ['image' => $images['background']->id]) : null,
            $guild['name'] ?? null,
            $guild['url'] ?? null,
            $guild['rank'] ?? null,
        );
    }
}
