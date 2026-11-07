<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Domain\GameAccount\GameAccountBatchData;
use App\Domain\GameAccount\GameAccountCursorData;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountImportRecordData;
use App\Domain\GameAccount\GameAccountLinkSelector;
use App\Domain\GameAccount\GameAccountRecordData;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Throwable;

/**
 * Read bounded pages of TFS accounts for operator-driven reconstruction import.
 *
 * This is a separate collaborator rather than more methods on the driver: enumeration is the only
 * paging concern in the package, and folding it into the driver pushed that class past its
 * maintainability budget.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class TfsAccountImportReader
{
    /**
     * Read identity fields only; a second match is sufficient to reject an ambiguous lookup.
     *
     * @return list<GameAccountRecordData>
     *
     * @throws GameAccountOperationException If the game account database cannot be read.
     */
    public function findForMigration(Connection $connection, GameAccountLinkSelector $selector, string $value): array
    {
        try {
            $query = $connection->table('accounts');
            match ($selector) {
                GameAccountLinkSelector::Id => $query->where('id', $value),
                GameAccountLinkSelector::Nickname => $query->whereRaw('LOWER(TRIM(name)) = ?', [$value]),
                GameAccountLinkSelector::Email => $query->whereRaw('LOWER(TRIM(email)) = ?', [$value]),
            };

            return $query->limit(2)->get(['id', 'name', 'email'])
                ->map(static fn (object $row): GameAccountRecordData => new GameAccountRecordData(
                    (string) $row->id, (string) $row->name, (string) $row->email,
                ))->values()->all();
        } catch (Throwable $exception) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::SourceUnavailable,
                'The TFS account database is unavailable.',
                $exception,
            );
        }
    }

    /**
     * Page through accounts using a keyset on the primary key.
     *
     * Keyset pagination is required rather than an offset because the sweep runs against the live game
     * database, where an offset scan degrades quadratically over a large account table. The cursor is
     * the last returned account id, so a resumed sweep neither revisits nor skips a row when accounts
     * are created between pages.
     */
    public function read(
        Connection $connection,
        TfsAccountSchemaProfile $profile,
        ?GameAccountCursorData $cursor,
        int $limit,
    ): GameAccountBatchData {
        $afterId = $this->cursorAccountId($cursor);

        try {
            $rows = $connection->table('accounts')
                ->select($profile->importColumns())
                ->when($afterId !== null, fn (Builder $query): Builder => $query->where('id', '>', $afterId))
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->all();
        } catch (Throwable $exception) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::SourceUnavailable,
                'The TFS account database is unavailable.',
                $exception,
            );
        }

        $accounts = array_values(array_map(
            fn (mixed $row): GameAccountImportRecordData => $this->importRecordFromRow($row, $profile),
            $rows,
        ));
        $complete = count($accounts) < $limit;
        $lastAccount = $accounts === [] ? null : $accounts[count($accounts) - 1];

        return new GameAccountBatchData(
            accounts: $accounts,
            nextCursor: $complete || $lastAccount === null
                ? null
                : new GameAccountCursorData($lastAccount->externalAccountId),
            complete: $complete,
        );
    }

    /**
     * Map one engine row to the canonical import record.
     *
     * The address is returned verbatim, exactly as the engine stores it: TFS schemas enforce no email
     * uniqueness and keep whatever case and padding was submitted, so normalization and duplicate
     * detection stay with core. A blank address becomes null so core can park the account instead of
     * treating an empty string as contactable.
     */
    private function importRecordFromRow(mixed $row, TfsAccountSchemaProfile $profile): GameAccountImportRecordData
    {
        if (! is_object($row)) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::SourceUnavailable,
                'The TFS account database returned an unreadable account row.',
            );
        }

        $privilegeColumn = $profile->privilegeColumn();
        $email = (string) ($row->email ?? '');

        return new GameAccountImportRecordData(
            externalAccountId: (string) ($row->id ?? ''),
            nickname: (string) ($row->name ?? ''),
            email: trim($email) === '' ? null : $email,
            privileged: $profile->isPrivileged((int) ($row->{$privilegeColumn} ?? 1)),
        );
    }

    /** Reject a cursor that is not a non-negative engine account id before it reaches the query. */
    private function cursorAccountId(?GameAccountCursorData $cursor): ?int
    {
        if ($cursor === null) {
            return null;
        }

        $accountId = filter_var($cursor->value, FILTER_VALIDATE_INT);

        if ($accountId === false || $accountId < 0) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::DriverApiIncompatible,
                'The supplied game-account cursor is not a valid TFS account identifier.',
            );
        }

        return $accountId;
    }
}
