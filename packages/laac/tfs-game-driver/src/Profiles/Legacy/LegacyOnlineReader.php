<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsOnlineSnapshotReader;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsPublicVocationPolicy;
use Laac\TfsGameDriver\TfsCharacterRowMapper;

final class LegacyOnlineReader extends NekiroTfsOnlineSnapshotReader
{
    public function __construct(
        LegacyCharacterSchema $schema,
        NekiroTfsPublicVocationPolicy $vocations,
        TfsCharacterRowMapper $mapper,
        int $maximum,
        private readonly int $world,
    ) {
        parent::__construct($schema, $vocations, $mapper, $maximum);
    }

    protected function members(Connection $connection, array $columns): Builder
    {
        return $connection->table('players')->join('accounts', 'accounts.id', '=', 'players.account_id')
            ->where('players.world_id', $this->world)->where('players.online', '>', 0)
            ->select($columns)->addSelect('accounts.group_id as account_type')->orderBy('players.id');
    }
}
