<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBan\GameBanSourceFailureException;
use Illuminate\Database\Connection;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroAccountBans;

final class LegacyAccountBans extends NekiroAccountBans
{
    protected const ACTIVE = 'laac_legacy_account_bans';

    protected const HISTORY = 'laac_legacy_ban_history';

    public function __construct(private readonly int $world) {}

    /**
     * Reject ambiguous active bans. The inherited write workflow takes a row lock before modifying the ban.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function current(Connection $connection, string $accountId, bool $lock = false): ?GameBanRecord
    {
        $rows = $connection->table(self::ACTIVE.' as ban')
            ->leftJoin('players as moderator', 'moderator.id', '=', 'ban.banned_by')
            ->where('ban.account_id', $accountId)->when($lock, fn ($query) => $query->lockForUpdate())
            ->limit(2)->get(['ban.*', 'moderator.name as moderator_name']);
        if ($rows->count() > 1) {
            throw new GameBanSourceFailureException('Multiple active TFS penalties require operator review.');
        }

        return $rows->isEmpty() ? null : $this->map($rows->first());
    }

    protected function assertEligible(Connection $connection, GameBanIdentity $identity): void
    {
        $account = $connection->table('accounts')->where('id', $identity->accountId)
            ->where('id', '<>', 1)->where('group_id', 1)->lockForUpdate()->first(['id', 'name', 'email']);
        if ($account === null || (new GameBanIdentity((string) $account->id, $account->name, $account->email))
            ->fingerprint() !== $identity->fingerprint()) {
            throw new GameBanConflictException('The linked game account identity could not be verified.');
        }
        // An account ban also affects logins in other worlds on the same legacy database.
        if ($connection->table('players')->where('account_id', $identity->accountId)->where('group_id', '<>', 1)
            ->lockForUpdate()->first(['id']) !== null) {
            throw new GameBanConflictException('The game account contains a protected character group.');
        }
    }

    protected function insert(Connection $connection, GameBanRecord $ban): void
    {
        $moderator = $connection->table('players')->where('id', $ban->moderatorId)->where('world_id', $this->world)
            ->where('deleted', 0)->whereIn('group_id', [4, 5, 6])->lockForUpdate()->first(['id']);
        if ($moderator === null || $ban->expiresAt > 2147483647) {
            throw new GameBanConflictException('The moderator or expiry is invalid for this game server.');
        }
        $connection->table('bans')->insert(['type' => 3, 'value' => $ban->accountId, 'param' => 0, 'active' => 1,
            'comment' => $ban->reason, 'added' => $ban->bannedAt, 'expires' => $ban->expiresAt === 0 ? -1 : $ban->expiresAt, 'admin_id' => $ban->moderatorId]);
    }

    protected function changeExisting(Connection $connection, GameBanRecord $before, ?GameBanRecord $after): void
    {
        $rows = $connection->table('bans')->where('type', 3)->where('active', 1)->where('value', $before->accountId);
        if ($after?->expiresAt > 2147483647
            || $rows->update($after === null ? ['active' => 0] : ['expires' => $after->expiresAt]) !== 1) {
            throw new GameBanConflictException('The game ban could not be changed.');
        }
    }
}
