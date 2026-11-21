<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;

final readonly class ReadHouseOwnership
{
    public function __construct(
        private HouseQueries $queries,
        private HouseConfiguration $configuration,
        private PublicCharacterEligibility $publicCharacters,
    ) {}

    /**
     * Public ownership respects character visibility; an owner ID must not disclose a protected/hidden name.
     *
     * @return array{name: string, url: string}|null
     *
     * @throws QueryException If the local character projection is unavailable.
     */
    public function getPublicOwner(GameHouse $house): ?array
    {
        $guildId = $house->owner_kind === 'guild' ? $house->owner_id : $house->guild_external_id;
        if ($guildId !== null && $house->owner_id !== null) {
            $guild = GameGuild::query()
                ->where($house->only(['server_key', 'driver_key', 'driver_profile']))
                ->where('external_id', $guildId)
                ->whereNull('source_missing_at')
                ->whereNull('deleted_at')
                ->first();

            return $guild === null ? null : [
                'name' => $guild->name,
                'url' => public_route('guilds.show', ['guildId' => $guild->id]),
            ];
        }
        if ($house->owner_kind !== 'character' || $house->owner_id === null) {
            return null;
        }
        $character = $this->publicCharacters->queryForServer($house->server_key)
            ->where('driver_key', $house->driver_key)
            ->where('driver_profile', $house->driver_profile)
            ->where('external_character_id', $house->owner_id)
            ->first();

        return $character === null ? null : [
            'name' => $character->name,
            'url' => public_route('characters.show', ['characterName' => $character->name]),
        ];
    }

    /**
     * Private ownership starts from the current actor's active link, never a caller-supplied account ID.
     *
     * @return Collection<int, GameHouse>
     *
     * @throws QueryException If account links, character identities or houses cannot be read.
     */
    public function getAccountHouses(User $user): Collection
    {
        if (! $this->configuration->isEnabled()) {
            return new Collection;
        }
        $scope = $this->configuration->getScope();
        $link = $user->gameAccountLinks()
            ->where($scope)
            ->where('status', GameAccountLinkStatus::Active)
            ->first();
        if ($link === null || $link->external_account_id === null) {
            return new Collection;
        }
        $characters = GameCharacter::query()
            ->select('external_character_id')
            ->where($scope)
            ->where('external_account_id', $link->external_account_id)
            ->whereNull('source_missing_at');

        return $this->queries->getCurrentQuery()
            ->where('owner_kind', 'character')
            ->whereIn('owner_id', $characters)
            ->orderBy('name')
            ->get();
    }

    /**
     * Bounded profile links supplement the existing section without assuming that a character can own only one home.
     *
     * @return Collection<int, GameHouse>
     *
     * @throws QueryException If the local publication cannot be read.
     */
    public function getCharacterHouses(string $name): Collection
    {
        if (! $this->configuration->isEnabled()) {
            return new Collection;
        }
        $scope = $this->configuration->getScope();
        $characters = $this->publicCharacters->queryForServer($scope['server_key'])
            ->select('external_character_id')
            ->where('driver_key', $scope['driver_key'])
            ->where('driver_profile', $scope['driver_profile'])
            ->where('name', $name);

        return $this->queries->getCurrentQuery()
            ->where('owner_kind', 'character')
            ->whereIn('owner_id', $characters)
            ->orderBy('name')
            ->limit(100)
            ->get();
    }

    /**
     * Only explicit source-confirmed association proves guild ownership; leader GUID alone is insufficient.
     *
     * @return Collection<int, GameHouse>
     *
     * @throws QueryException If guild houses cannot be read from the local publication.
     */
    public function getGuildHouses(GameGuild $guild): Collection
    {
        if (! $this->configuration->isEnabled()) {
            return new Collection;
        }

        return GameHouse::query()
            ->where($guild->only(['server_key', 'driver_key', 'driver_profile']))
            ->whereNull('source_missing_at')
            ->whereNotNull('owner_id')
            ->where('guild_external_id', $guild->external_id)
            ->orderBy('name')
            ->get();
    }
}
