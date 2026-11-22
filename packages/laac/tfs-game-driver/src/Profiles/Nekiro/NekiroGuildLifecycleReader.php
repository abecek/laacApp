<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Laac\TfsGameDriver\Contracts\TfsGuildLifecycleReaderInterface;
use PDOException;
use RuntimeException;
use Throwable;

final readonly class NekiroGuildLifecycleReader implements TfsGuildLifecycleReaderInterface
{
    /**
     * Capture role, current level, ban and lifecycle eligibility from one coherent read transaction.
     *
     * @throws QueryException If the source snapshot fails.
     * @throws RuntimeException If the candidate set would be truncated.
     * @throws PDOException If snapshot transaction setup or commit fails.
     * @throws Throwable If transaction lifecycle extensions fail.
     */
    public function read(Connection $connection, string $guildId, int $createdAt,
        int $maximum): ?GuildLifecycleSnapshotData
    {
        return $connection->transaction(function () use ($connection, $guildId, $createdAt, $maximum) {
            $guild = $connection->table('guilds')->where('id', $guildId)->where('creationdata', $createdAt)->first();
            if ($guild === null) {
                return null;
            }
            $members = $connection->table('guild_membership as membership')
                ->join('players as player', 'player.id', '=', 'membership.player_id')
                ->join('accounts as account', 'account.id', '=', 'player.account_id')
                ->join('guild_ranks as rank', fn ($join) => $join->on('rank.id', '=', 'membership.rank_id')
                    ->on('rank.guild_id', '=', 'membership.guild_id'))
                ->where('membership.guild_id', $guildId)->orderBy('player.id')->limit($maximum + 1)
                ->select(['player.id', 'player.name', 'player.account_id', 'player.level', 'player.group_id',
                    'player.deletion', 'player.deleted', 'rank.id as rank_id', 'rank.level as role'])
                ->selectSub($connection->table('account_bans')->selectRaw('COUNT(*)')
                    ->whereColumn('account_id', 'player.account_id')
                    ->where(fn ($query) => $query->where('expires_at', 0)->orWhere('expires_at', '>', time())),
                    'banned')->get();
            $total = $connection->table('guild_membership')->where('guild_id', $guildId)->count();
            if ($members->count() > $maximum || $members->count() !== $total) {
                throw new RuntimeException('Guild lifecycle membership is incomplete or exceeds its read limit.');
            }
            $owner = $connection->table('players')->where('id', $guild->ownerid)->first(['account_id']);
            $ban = $owner === null ? null : $connection->table('account_bans')
                ->where('account_id', $owner->account_id)->where('expires_at', 0)->first();
            $rows = $members->map(static fn ($member): array => ['id' => (string) $member->id,
                'name' => (string) $member->name,
                'account' => (string) $member->account_id, 'rank' => (string) $member->rank_id,
                'role' => (int) $member->role, 'level' => (int) $member->level,
                'eligible' => (int) $member->banned === 0 && (int) $member->deleted === 0
                    && (int) $member->deletion === 0
                    && in_array((int) $member->group_id,
                        NekiroTfsCharacterSchemaProfile::DEFAULT_PUBLIC_GROUP_IDS, true)])
                ->all();
            $war = $connection->table('guild_wars')->where(fn ($query) => $query->where('guild1', $guildId)
                ->orWhere('guild2', $guildId))->where('status', 1)->where('ended', 0)->exists();

            return new GuildLifecycleSnapshotData((string) $guild->ownerid, $rows, $ban === null ? null :
                ['started' => (string) $ban->banned_at, 'moderator' => (string) $ban->banned_by,
                    'reason_hash' => hash('sha256', (string) $ban->reason)], $war,
                $this->ownsGuildHouse($connection, $guildId, $createdAt));
        });
    }

    /** @throws QueryException If source acknowledgement metadata cannot be read. */
    public function joinTime(Connection $connection, string $commandId, string $payloadHash): ?int
    {
        $time = $connection->table('laac_bridge_commands')->where('id', $commandId)
            ->where('payload_hash', $payloadHash)->where('operation', 'guild.join.v1')
            ->where('state', 'applied')->where('result_code', 'joined')->value('completed_at');

        return is_numeric($time) && (int) $time > 0 ? (int) $time : null;
    }

    /**
     * Require source-confirmed guild association on profiles with the optional house storage installed.
     *
     * @throws QueryException If house ownership evidence cannot be read.
     */
    private function ownsGuildHouse(Connection $connection, string $guildId, int $createdAt): bool
    {
        return $connection->getSchemaBuilder()->hasTable('engine_house_owners')
            && $connection->table('engine_house_owners as evidence')
                ->join('houses as house', 'house.id', '=', 'evidence.house_id')
                ->where('evidence.guild_id', $guildId)
                ->where('evidence.acquired_at', '>=', $createdAt)
                ->where('evidence.house_kind', 'guild_house')
                ->where('house.owner', '<>', 0)
                ->whereColumn('house.owner', 'evidence.player_id')
                ->exists();
    }
}
