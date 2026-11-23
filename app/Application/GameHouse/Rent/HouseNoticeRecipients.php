<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\LazyCollection;
use Throwable;

final class HouseNoticeRecipients
{
    /**
     * Recheck the verified recipient against the source account that owned the house or was charged.
     *
     * @param  array<string, string>  $scope
     *
     * @throws QueryException If the verified recipient or active link cannot be read.
     * @throws Throwable If a retrieval listener fails.
     */
    public function getVerifiedOwner(?int $userId, array $scope, string $accountId): ?User
    {
        if ($userId === null) {
            return null;
        }

        return User::query()
            ->whereNotNull('email_verified_at')
            ->whereHas('gameAccountLinks', fn ($link) => $link
                ->where($scope)
                ->where('status', GameAccountLinkStatus::Active)
                ->where('external_account_id', $accountId))
            ->find($userId);
    }

    /**
     * Resolve current guild officers into distinct verified LAAC accounts.
     *
     * @return LazyCollection<int, User>
     *
     * @throws QueryException If guild ranks or members cannot be read.
     * @throws Throwable If a retrieval listener fails while reading the officers.
     */
    public function guildOfficers(GameGuild $guild): LazyCollection
    {
        $scope = $guild->only(['server_key', 'driver_key', 'driver_profile']);
        $viceLeaderRanks = $guild->ranks()->where('data->level', 2)->pluck('external_id');
        $officers = $guild->memberships()->whereIn('data->rank_id', $viceLeaderRanks)->pluck('character_id');
        $officers->push($guild->leader_id);

        $accounts = GameCharacter::query()->where($scope)->whereNull('source_missing_at')
            ->whereIn('external_character_id', $officers)->select('external_account_id');
        $recipients = UserGameAccountLink::query()->where($scope)->where('status', GameAccountLinkStatus::Active)
            ->whereIn('external_account_id', $accounts)->select('user_id');

        return User::query()->whereIn('id', $recipients)->whereNotNull('email_verified_at')->cursor();
    }
}
