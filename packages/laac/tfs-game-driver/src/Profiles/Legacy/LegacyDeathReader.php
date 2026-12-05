<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsDeathSnapshotReader;

final class LegacyDeathReader extends NekiroTfsDeathSnapshotReader
{
    public function __construct(private readonly int $world) {}

    /** One final hit per death, including summons with both a master and an environment name. */
    protected function rankedDeaths(Connection $source): Builder
    {
        $finalHit = $source->table('killers')->selectRaw('death_id, MIN(id) AS kill_id')
            ->where('final_hit', 1)->groupBy('death_id');

        return $source->table('player_deaths as death')->join('players as victim', 'victim.id', '=', 'death.player_id')
            ->leftJoinSub($finalHit, 'hit', 'hit.death_id', '=', 'death.id')
            ->leftJoin('player_killers as pk', 'pk.kill_id', '=', 'hit.kill_id')
            ->leftJoin('players as attacker', function ($join) {
                $join->on('attacker.id', '=', 'pk.player_id')->where('attacker.world_id', $this->world)
                    ->where('attacker.deleted', 0)->where('attacker.group_id', 1)
                    ->whereExists(fn (Builder $account) => $account->selectRaw('1')->from('accounts')
                        ->whereColumn('accounts.id', 'attacker.account_id')->where('accounts.group_id', 1));
            })
            ->leftJoin('environment_killers as env', 'env.kill_id', '=', 'hit.kill_id')
            ->where('victim.world_id', $this->world)
            ->select('death.player_id', 'death.date as time', 'death.level')
            ->selectRaw("COALESCE(attacker.name, env.name, 'Unknown') AS killed_by")
            ->selectRaw('CASE WHEN attacker.id IS NULL THEN 0 ELSE 1 END AS is_player')
            ->selectRaw('ROW_NUMBER() OVER (ORDER BY death.date DESC, death.id DESC) AS global_rank');
    }
}
