<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroGuildReader;
use LogicException;

/** Restrict every relation to guilds in the configured world before applying the snapshot limit. */
final class LegacyGuildReader extends NekiroGuildReader
{
    public function __construct(private readonly int $world) {}

    /** @SuppressWarnings("PHPMD.UnusedFormalParameter") The stock table and columns are overridden by the legacy query. */
    protected function query(Connection $connection, string $key, string $table, array $columns): Builder
    {
        $guilds = $connection->table('guilds as g')->where('g.world_id', $this->world);

        return match ($key) {
            'guilds' => $guilds->select('g.id as external_id', 'g.name', 'g.ownerid as leader_id', 'g.creationdata'),
            'ranks' => $guilds->join('guild_ranks as r', 'g.id', '=', 'r.guild_id')
                ->select('r.id as external_id', 'r.guild_id', 'r.name', 'r.level'),
            'memberships' => $guilds->join('guild_ranks as r', 'g.id', '=', 'r.guild_id')
                ->join('players as p', 'p.rank_id', '=', 'r.id')->whereColumn('p.world_id', 'g.world_id')
                ->select('p.id as external_id', 'p.id as character_id', 'r.guild_id', 'p.rank_id', 'p.guildnick as nick'),
            'invites' => $guilds->join('guild_invites as i', 'i.guild_id', '=', 'g.id')
                ->join('players as p', 'p.id', '=', 'i.player_id')->whereColumn('p.world_id', 'g.world_id')
                ->select('p.id as character_id', 'i.guild_id'),
            'wars' => $this->warSnapshot($connection, $guilds),
            'kills' => $this->kills($connection, $this->wars($guilds)),
            default => throw new LogicException('Unknown legacy guild dataset.'),
        };
    }

    private function warSnapshot(Connection $connection, Builder $guilds): Builder
    {
        $wars = $this->wars($guilds)->select('w.id as external_id', 'w.guild_id as guild_one_id',
            'w.enemy_id as guild_two_id', 'g.name as name1', 'e.name as name2', 'w.begin as started')
            ->selectRaw('CASE WHEN w.status = 4 THEN 1 ELSE w.status END AS status')
            ->selectRaw('CASE WHEN w.status IN (2,3,5) THEN w.end ELSE 0 END AS ended');
        if (! $connection->getSchemaBuilder()->hasTable('laac_bridge_wars')) {
            return $wars;
        }
        $wars->addSelect(['terminal_receipt' => $connection->table('laac_bridge_wars')
            ->select('terminal_receipt')->whereColumn('war_id', 'w.id')->whereColumn('world_id', 'g.world_id')]);

        $archived = $connection->table('laac_bridge_wars as ledger')->where('ledger.world_id', $this->world)
            ->whereNotNull('ledger.terminal_receipt')->whereNotExists(fn ($q) => $q
            ->selectRaw('1')->from('guild_wars')->whereColumn('guild_wars.id', 'ledger.war_id'))
            ->select(['ledger.war_id as external_id', 'ledger.guild_one as guild_one_id', 'ledger.guild_two as guild_two_id',
                'ledger.name_one as name1', 'ledger.name_two as name2', 'ledger.started_at as started'])
            ->selectRaw('5 AS status')->addSelect(['ledger.ended_at as ended', 'ledger.terminal_receipt']);

        // Apply the shared snapshot limit to both live and archived wars together.
        return $connection->query()->fromSub($wars->unionAll($archived), 'world_wars');
    }

    private function wars(Builder $guilds): Builder
    {
        return $guilds->join('guild_wars as w', 'w.guild_id', '=', 'g.id')
            ->join('guilds as e', 'e.id', '=', 'w.enemy_id')->whereColumn('g.world_id', 'e.world_id');
    }

    private function kills(Connection $connection, Builder $wars): Builder
    {
        $finalHit = $connection->table('killers')->where('final_hit', 1)
            ->selectRaw('death_id, MIN(id) AS kill_id')->groupBy('death_id');

        return $wars->join('guild_kills as k', 'k.war_id', '=', 'w.id')
            ->join('player_deaths as d', 'd.id', '=', 'k.death_id')
            ->join('players as victim', 'victim.id', '=', 'd.player_id')->whereColumn('victim.world_id', 'g.world_id')
            ->leftJoinSub($finalHit, 'hit', 'hit.death_id', '=', 'd.id')
            ->leftJoin('player_killers as pk', 'pk.kill_id', '=', 'hit.kill_id')
            ->leftJoin('players as killer', function ($join) {
                $join->on('killer.id', '=', 'pk.player_id')->on('killer.world_id', '=', 'g.world_id');
            })
            ->select('k.id as external_id', 'k.guild_id', 'k.war_id', 'd.date as occurred_at', 'victim.name as target')
            ->selectRaw("COALESCE(killer.name, 'Unknown') AS killer")
            ->selectRaw('CASE WHEN k.guild_id = w.guild_id THEN w.enemy_id ELSE w.guild_id END AS target_guild_id');
    }
}
