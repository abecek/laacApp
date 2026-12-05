<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use App\Application\GameDriver\Data\CharacterDeletionTarget;
use App\Domain\GameCharacter\CharacterDeletionBlockedException;
use App\Domain\GameCharacter\CharacterDeletionRejectedException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connection;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroCharacterDeletion;

final readonly class LegacyCharacterDeletion extends NekiroCharacterDeletion
{
    protected const MARKER = 'deleted';

    public function __construct(LegacyCharacterSchema $schema, Repository $config, private int $world)
    {
        parent::__construct($schema, $config);
    }

    protected function identity(?object $player, CharacterDeletionTarget $target): void
    {
        parent::identity($player, $target);
        if ((int) $player->world_id !== $this->world || $target->accountId === '1') {
            throw new CharacterDeletionRejectedException('This character cannot be removed from this world.');
        }
    }

    /** The stock delete trigger releases houses by owner ID across every world, including guild halls. */
    protected function checkDependencies(Connection $connection, object $player): void
    {
        $blocked = $connection->table('accounts')->where('id', $player->account_id)->where('group_id', 1)
            ->where('blocked', 0)->doesntExist();
        if ($blocked || (int) $player->online !== 0) {
            throw new CharacterDeletionBlockedException('This character is online or its account is protected.');
        }
        foreach (['houses' => 'owner', 'house_auctions' => 'player_id', 'bans' => 'admin_id'] as $table => $column) {
            if ($connection->table($table)->where($column, $player->id)->lockForUpdate()->first([$column]) !== null) {
                throw new CharacterDeletionBlockedException('This character owns a house, has a bid or issued a penalty.');
            }
        }
        if ($connection->table('bans')->whereIn('type', [2, 5])->where('value', $player->id)->exists()
            || $connection->table('bans')->where('type', 3)->where('active', 1)->where('value', $player->account_id)
                ->where(fn ($ban) => $ban->where('expires', '<=', 0)->orWhere('expires', '>', time()))->exists()) {
            throw new CharacterDeletionBlockedException('A game penalty prevents character deletion.');
        }
    }
}
