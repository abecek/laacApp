<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Naming;

use App\Application\GameGuild\Notifications\GuildNameChangeRequiredNotification;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\User;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") Resolve the recipient through the local source projection. */
final class NotifyGuildLeaderOfNameHold
{
    /**
     * Queue mail for the verified account linked to the guild leader at the time of the hold.
     *
     * @throws QueryException If the leader or verified account cannot be read.
     * @throws Throwable If a model lifecycle listener or a notification dispatch hook fails.
     */
    public function send(GameGuild $guild, string $reason): void
    {
        if (config('game-guilds.name_strike_mail_enabled') !== true) {
            return;
        }

        $scope = $guild->only(['server_key', 'driver_key', 'driver_profile']);
        $account = GameCharacter::query()->where($scope)->where('external_character_id', $guild->leader_id)
            ->whereNull('source_missing_at')->value('external_account_id');
        if ($account === null) {
            return;
        }

        $link = UserGameAccountLink::query()->where($scope)->where('external_account_id', $account)
            ->where('status', GameAccountLinkStatus::Active)->first();
        $leader = $link === null ? null : User::query()->whereNotNull('email_verified_at')
            ->where('status', '!=', PublicUserStatus::Deleted->value)->find($link->user_id);
        $leader?->notify(new GuildNameChangeRequiredNotification($guild->id, $guild->name, $reason));
    }
}
