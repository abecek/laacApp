<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanHistoryRecord;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use stdClass;
use Throwable;

class NekiroAccountBans
{
    protected const ACTIVE = 'account_bans';

    protected const HISTORY = 'account_ban_history';

    /**
     * Read bounded historical rows; actual removal time is not the originally scheduled expiry.
     *
     * @return list<GameBanHistoryRecord>
     *
     * @throws QueryException If the historical table or moderator names cannot be read.
     */
    public function history(Connection $connection, int $limit): array
    {
        return $connection->table(static::HISTORY.' as history')
            ->leftJoin('players as moderator', 'moderator.id', '=', 'history.banned_by')
            ->orderBy('history.id')->limit($limit + 1)
            ->get(['history.*', 'moderator.name as moderator_name'])
            ->map(fn (stdClass $row): GameBanHistoryRecord => new GameBanHistoryRecord(
                (string) $row->id,
                new GameBanRecord((string) $row->account_id, (string) $row->reason, (int) $row->banned_at,
                    0, (string) $row->banned_by, $row->moderator_name),
                (int) $row->expired_at,
            ))->all();
    }

    /** @return list<GameBanRecord> */
    public function snapshot(Connection $connection, int $timestamp, int $limit): array
    {
        return $connection->table(static::ACTIVE.' as account_bans')
            ->leftJoin('players as moderator', 'moderator.id', '=', 'account_bans.banned_by')
            ->where(fn (Builder $query): Builder => $query->where('expires_at', 0)
                ->orWhere('expires_at', '>=', $timestamp))
            ->orderBy('account_bans.account_id')->limit($limit + 1)
            ->get(['account_bans.*', 'moderator.name as moderator_name'])
            ->map(fn (stdClass $row): GameBanRecord => $this->map($row))->all();
    }

    /**
     * Read the current row, including expired rows that still occupy the primary key.
     *
     * @throws QueryException If the source row cannot be read.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function current(Connection $connection, string $accountId, bool $lock = false): ?GameBanRecord
    {
        $row = $connection->table(static::ACTIVE.' as account_bans')
            ->leftJoin('players as moderator', 'moderator.id', '=', 'account_bans.banned_by')
            ->where('account_bans.account_id', $accountId)
            ->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())
            ->first(['account_bans.*', 'moderator.name as moderator_name']);

        return $row === null ? null : $this->map($row);
    }

    /** Lookup identity without querying passwords or account security fields. */
    public function identity(Connection $connection, string $accountId): ?GameBanIdentity
    {
        $row = $connection->table('accounts')->where('id', $accountId)->first(['id', 'name', 'email']);

        return $row === null ? null : new GameBanIdentity((string) $row->id, (string) $row->name, (string) $row->email);
    }

    /**
     * Compare the complete previous row under lock. Only SQL on the runtime game connection is written.
     *
     * @throws GameBanConflictException When the identity, privileges, moderator, or source state fails validation.
     * @throws QueryException|Throwable When the engine transaction cannot be confirmed.
     */
    public function write(
        Connection $connection,
        GameBanIdentity $identity,
        ?GameBanRecord $before,
        ?GameBanRecord $after,
    ): void {
        $connection->transaction(function () use ($connection, $identity, $before, $after): void {
            $this->assertTransition($identity, $before, $after);
            $this->assertEligible($connection, $identity);
            $current = $this->current($connection, $identity->accountId, lock: true);
            if ($current?->fingerprint() !== $before?->fingerprint()
                || ($current !== null && ! $current->isActiveAt(now()->timestamp))) {
                throw new GameBanConflictException(
                    'The game ban changed or expired. Refresh before attempting this action.');
            }

            if ($before === null) {
                assert($after !== null);
                $this->insert($connection, $after);

                return;
            }

            $this->changeExisting($connection, $before, $after);
        });
    }

    /**
     * Archive early removal in the same transaction; shortening retains the original source reason.
     *
     * @throws QueryException If a source write fails.
     * @throws GameBanConflictException If the locked row cannot be changed exactly once.
     */
    protected function changeExisting(Connection $connection, GameBanRecord $before, ?GameBanRecord $after): void
    {
        $query = $connection->table('account_bans')->where('account_id', $before->accountId);
        if ($after !== null) {
            if ($query->update(['expires_at' => $after->expiresAt]) !== 1) {
                throw new GameBanConflictException('The game ban could not be changed.');
            }

            return;
        }
        $connection->table('account_ban_history')->insert([
            'account_id' => $before->accountId, 'reason' => $before->reason,
            'banned_at' => $before->bannedAt, 'expired_at' => now()->timestamp,
            'banned_by' => $before->moderatorId,
        ]);
        if ($query->delete() !== 1) {
            throw new GameBanConflictException('The game ban could not be removed.');
        }
    }

    /** @throws GameBanConflictException If the requested row does not describe the same target and safe transition. */
    private function assertTransition(
        GameBanIdentity $identity,
        ?GameBanRecord $before,
        ?GameBanRecord $after,
    ): void {
        foreach ([$before, $after] as $record) {
            if ($record !== null && $record->accountId !== $identity->accountId) {
                throw new GameBanConflictException('A game ban operation must target exactly one verified account.');
            }
        }
        if ($before === null && $after === null) {
            throw new GameBanConflictException('An empty game ban operation is invalid.');
        }
        if ($before === null || $after === null) {
            return;
        }
        $this->assertShortening($before, $after);
    }

    /** @throws GameBanConflictException If an existing ban would be extended or have original details replaced. */
    private function assertShortening(GameBanRecord $before, GameBanRecord $after): void
    {
        if ($before->reason !== $after->reason || $before->bannedAt !== $after->bannedAt
            || $before->moderatorId !== $after->moderatorId || $after->expiresAt <= now()->timestamp
            || ($before->expiresAt !== 0 && $after->expiresAt >= $before->expiresAt)) {
            throw new GameBanConflictException(
                'Only shortening the expiry without changing original ban details is supported.');
        }
    }

    /** @throws GameBanConflictException If the engine identity changed or can bypass an account ban. */
    protected function assertEligible(Connection $connection, GameBanIdentity $identity): void
    {
        $account = $connection->table('accounts')->where('id', $identity->accountId)
            ->lockForUpdate()->first(['id', 'name', 'email', 'type']);
        if ($account === null || ! in_array((int) $account->type, [1, 2, 3], true)) {
            throw new GameBanConflictException('The game account is missing or has a protected account type.');
        }

        $actual = new GameBanIdentity((string) $account->id, (string) $account->name, (string) $account->email);
        if ($actual->fingerprint() !== $identity->fingerprint()) {
            throw new GameBanConflictException('The linked game account identity could not be verified.');
        }
        $characters = $connection->table('players')->where('account_id', $identity->accountId)
            ->lockForUpdate()->get(['group_id']);
        foreach ($characters as $character) {
            if (! in_array((int) $character->group_id, [1, 2, 3], true)) {
                throw new GameBanConflictException('The game account contains a protected character group.');
            }
        }
    }

    /** @throws GameBanConflictException If the configured moderator character is not valid. */
    protected function insert(Connection $connection, GameBanRecord $ban): void
    {
        $moderator = $connection->table('players')->where('id', $ban->moderatorId)
            ->whereIn('group_id', [4, 5, 6])->lockForUpdate()->first(['id']);
        if ($moderator === null) {
            throw new GameBanConflictException('The configured TFS moderator character is missing or not staff.');
        }

        $connection->table('account_bans')->insert([
            'account_id' => $ban->accountId, 'reason' => $ban->reason, 'banned_at' => $ban->bannedAt,
            'expires_at' => $ban->expiresAt, 'banned_by' => $ban->moderatorId,
        ]);
    }

    protected function map(stdClass $row): GameBanRecord
    {
        return new GameBanRecord(
            (string) $row->account_id, (string) $row->reason, (int) $row->banned_at,
            (int) $row->expires_at, (string) $row->banned_by,
            $row->moderator_name === null ? null : (string) $row->moderator_name,
        );
    }
}
