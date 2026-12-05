<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroGuildLifecycleReader;
use PDOException;
use RuntimeException;
use Throwable;

final readonly class LegacyGuildLifecycleReader extends NekiroGuildLifecycleReader
{
    public function __construct(private int $world, private bool $guildHalls) {}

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
            $guild = $connection->table('guilds')->where('world_id', $this->world)->where('id', $guildId)->where('creationdata', $createdAt)->first();
            if ($guild === null) {
                return null;
            }
            $members = $connection->table('laac_legacy_membership as membership')
                ->join('players as player', 'player.id', '=', 'membership.player_id')
                ->join('accounts as account', 'account.id', '=', 'player.account_id')
                ->join('guild_ranks as rank', fn ($join) => $join->on('rank.id', '=', 'membership.rank_id')
                    ->on('rank.guild_id', '=', 'membership.guild_id'))
                ->where('membership.guild_id', $guildId)->orderBy('player.id')->limit($maximum + 1)
                ->select(['player.id', 'player.name', 'player.account_id', 'player.level', 'player.group_id',
                    'player.deleted', 'account.group_id as account_group', 'rank.id as rank_id', 'rank.level as role'])
                ->selectSub($connection->table('laac_legacy_account_bans')->selectRaw('COUNT(*)')
                    ->whereColumn('account_id', 'player.account_id')
                    ->where(fn ($query) => $query->where('expires_at', 0)->orWhere('expires_at', '>', time())),
                    'banned')->get();
            $total = $connection->table('laac_legacy_membership')->where('guild_id', $guildId)->count();
            if ($members->count() > $maximum || $members->count() !== $total) {
                throw new RuntimeException('Guild lifecycle membership is incomplete or exceeds its read limit.');
            }
            $owner = $connection->table('players')->where('id', $guild->ownerid)->first(['account_id']);
            $ban = $owner === null ? null : $connection->table('laac_legacy_account_bans')
                ->where('account_id', $owner->account_id)->where('expires_at', 0)->first();
            $rows = $members->map($this->member(...))->all();
            $war = $connection->table('guild_wars')->where(fn ($query) => $query->where('guild_id', $guildId)
                ->orWhere('enemy_id', $guildId))->whereIn('status', [1, 4])->exists();

            return new GuildLifecycleSnapshotData((string) $guild->ownerid, $rows, $ban === null ? null :
                ['started' => (string) $ban->banned_at, 'moderator' => (string) $ban->banned_by,
                    'reason_hash' => hash('sha256', (string) $ban->reason)], $war,
                $this->guildHalls && $connection->table('houses')->where('world_id', $this->world)
                    ->where('guild', '<>', 0)->where('owner', $guildId)->exists());
        });
    }

    private function member(object $member): array
    {
        return ['id' => (string) $member->id,
            'name' => (string) $member->name,
            'account' => (string) $member->account_id, 'rank' => (string) $member->rank_id,
            'role' => (int) $member->role, 'level' => (int) $member->level,
            'eligible' => (int) $member->banned === 0
                && (int) $member->deleted === 0
                && (int) $member->group_id === 1 && (int) $member->account_group === 1 && (int) $member->account_id !== 1];
    }
}
