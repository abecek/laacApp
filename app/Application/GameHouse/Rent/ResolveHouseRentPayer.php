<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;

/** Resolves the current payer independently of billing so a guild bank can be introduced later. */
final class ResolveHouseRentPayer
{
    public function getOwnershipKey(GameHouse $house): string
    {
        $guild = $this->getGuildId($house);
        if ($guild !== null) {
            return 'guild:'.$guild.':'.($house->acquisition_operation_id ?? '');
        }

        return 'character:'.$house->owner_id.':'.($house->ownership_revision ?? '');
    }

    /** @return array{character: GameCharacter, guild: string, user: int|null}|null */
    public function getPayer(GameHouse $house): ?array
    {
        $scope = $house->only(['server_key', 'driver_key', 'driver_profile']);
        $guild = $this->getGuildId($house);
        $characterId = $house->owner_id;
        if ($guild !== null) {
            $leader = GameGuild::query()->where($scope)->where('external_id', $guild)
                ->whereNull('source_missing_at')->whereNull('deleted_at')->value('leader_id');
            $representative = $house->owner_kind === 'guild' ? $house->representative_id : $house->owner_id;
            if ($leader === null || $leader !== $representative) {
                return null;
            }
            $characterId = $representative;
        } elseif (($house->source_type ?? $house->local_type) === 'guild_house') {
            return null;
        }
        $character = GameCharacter::query()->where($scope)->where('external_character_id', $characterId)
            ->whereNull('source_missing_at')->first();
        if ($character === null) {
            return null;
        }
        $user = UserGameAccountLink::query()->where($scope)->where('status', 'active')
            ->where('external_account_id', $character->external_account_id)->value('user_id');

        return [
            'character' => $character,
            'guild' => $guild ?? '0',
            'user' => $user === null ? null : (int) $user,
        ];
    }

    private function getGuildId(GameHouse $house): ?string
    {
        return $house->owner_kind === 'guild' ? $house->owner_id : $house->guild_external_id;
    }
}
