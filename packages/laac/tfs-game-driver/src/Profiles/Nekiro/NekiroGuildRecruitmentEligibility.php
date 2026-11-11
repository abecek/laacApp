<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameGuild\Data\GuildRecruitmentRequirementsData;
use App\Domain\GameGuild\GuildActionRejectedException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Laac\TfsGameDriver\Contracts\TfsGuildRecruitmentEligibilityInterface;

final readonly class NekiroGuildRecruitmentEligibility implements TfsGuildRecruitmentEligibilityInterface
{
    /**
     * Use one current source read; neither login state nor founder-specific rules apply to sending recruitment.
     *
     * @throws GuildActionRejectedException If ownership, lifecycle, level or premium requirements fail.
     * @throws QueryException If the source read fails.
     */
    public function assertEligible(Connection $connection, GuildRecruitmentRequirementsData $requirements): void
    {
        $candidate = $connection->table('players as player')->join('accounts as account',
            'account.id', '=', 'player.account_id')->where('player.id', $requirements->characterId)
            ->where('player.account_id', $requirements->accountId)->where('player.deletion', 0)
            ->where('player.deleted', 0)
            ->whereIn('player.group_id', NekiroTfsCharacterSchemaProfile::DEFAULT_PUBLIC_GROUP_IDS)
            ->first(['player.level', 'account.premium_ends_at']);
        if ($candidate === null) {
            throw new GuildActionRejectedException('The character or its ownership has changed.');
        }
        if ((int) $candidate->level < $requirements->minimumLevel) {
            throw new GuildActionRejectedException('The selected character does not meet the recruitment level.');
        }
        if ($requirements->premiumRequired && (int) $candidate->premium_ends_at <= time()) {
            throw new GuildActionRejectedException('Premium is required to join this guild.');
        }
    }
}
