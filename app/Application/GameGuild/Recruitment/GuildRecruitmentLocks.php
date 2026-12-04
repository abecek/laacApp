<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildRecruitmentRequest;
use Illuminate\Database\QueryException;

final readonly class GuildRecruitmentLocks
{
    /**
     * Inside an app transaction, lock relevant guilds by ID before the target and individual request rows.
     * All portal creation/admission/cleanup paths share this order across guilds acting on the same character.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws QueryException If local coordination rows cannot be locked.
     */
    public function character(array $scope, string $characterId, ?int $guildId = null): ?GameCharacter
    {
        $guilds = GuildRecruitmentRequest::query()->where('character_id', $characterId)
            ->whereIn('state', ['pending', 'officer_review', 'processing'])
            ->whereIn('guild_id', GameGuild::query()->where($scope)->select('id'))->pluck('guild_id');
        if ($guildId !== null) {
            $guilds->push($guildId);
        }
        GameGuild::query()->where($scope)->whereIn('id', $guilds->unique())
            ->orderBy('id')->lockForUpdate()->get(['id']);

        return GameCharacter::query()->where($scope)->where('external_character_id', $characterId)
            ->lockForUpdate()->first();
    }
}
