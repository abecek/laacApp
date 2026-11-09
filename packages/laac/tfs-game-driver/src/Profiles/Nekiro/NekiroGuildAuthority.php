<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Laac\TfsGameDriver\Contracts\TfsGuildAuthorityInterface;

final class NekiroGuildAuthority implements TfsGuildAuthorityInterface
{
    /**
     * Verify the actual owner first; a rank merely named Leader must never confer ownership.
     *
     * @param  list<string>  $accountIds
     *
     * @throws QueryException If current source authorization cannot be verified.
     */
    public function role(Connection $connection, string $guildId, array $accountIds, int $createdAt): string
    {
        $roles = $this->characterRoles($connection, $guildId, $accountIds, $createdAt);
        foreach (['leader', 'vice_leader', 'member'] as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        return 'outsider';
    }

    /**
     * Resolve each eligible owned character independently; rank level three alone is not guild ownership.
     *
     * @param  list<string>  $accountIds
     * @return array<array-key, string>
     *
     * @throws QueryException If source ownership, bans or membership cannot be read.
     */
    public function characterRoles(Connection $connection, string $guildId, array $accountIds, int $createdAt): array
    {
        $guild = $connection->table('guilds')->where('id', $guildId)->where('creationdata', $createdAt)->first();
        if ($guild === null) {
            return [];
        }
        $players = $connection->table('players')->whereIn('account_id', $accountIds)
            ->where('deletion', 0)->where('deleted', 0)
            ->whereIn('group_id', NekiroTfsCharacterSchemaProfile::DEFAULT_PUBLIC_GROUP_IDS)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('account_bans')
                ->whereColumn('account_bans.account_id', 'players.account_id')
                ->where(fn ($bans) => $bans->where('expires_at', 0)->orWhere('expires_at', '>', time())))
            ->pluck('id')->map(static fn ($id): string => (string) $id)->all();
        $levels = $connection->table('guild_membership as membership')
            ->join('guild_ranks as ranks', 'ranks.id', '=', 'membership.rank_id')
            ->where('membership.guild_id', $guildId)->where('ranks.guild_id', $guildId)
            ->whereIn('membership.player_id', $players)->pluck('ranks.level', 'membership.player_id');
        $roles = [];
        foreach ($levels as $characterId => $level) {
            $roles[$characterId] = (int) $level === 2 ? 'vice_leader' : 'member';
        }
        if (in_array((string) $guild->ownerid, $players, true)) {
            $roles[(string) $guild->ownerid] = 'leader';
        }

        return $roles;
    }
}
