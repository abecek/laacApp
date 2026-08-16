<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class TfsCharacterBulkReader
{
    public function __construct(
        private NekiroTfsPublicVocationPolicy $publicVocations,
    ) {}

    /** Read one bounded keyset page without selecting credentials or engine-private character state. */
    public function read(
        Connection $connection,
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameCharacterBatchData {
        $afterId = $this->cursorCharacterId($cursor);

        try {
            $rows = $connection->table('players')
                ->select(TfsCharacterSchemaProfile::readColumns())
                ->when($afterId !== null, fn (Builder $query): Builder => $query->where('id', '>', $afterId))
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->all();
        } catch (Throwable $exception) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::SourceUnavailable,
                'The TFS character database is unavailable.',
                $exception,
            );
        }

        $characters = array_values(array_map(
            fn (mixed $row): GameCharacterData => $this->characterFromRow($row),
            $rows,
        ));
        $complete = count($characters) < $limit;
        $lastCharacter = $characters === [] ? null : $characters[count($characters) - 1];

        return new GameCharacterBatchData(
            characters: $characters,
            nextCursor: $complete || $lastCharacter === null
                ? null
                : new GameSyncCursorData($lastCharacter->externalCharacterId),
            complete: $complete,
        );
    }

    /** Map only the stable fields shared by the canonical character contract. */
    private function characterFromRow(mixed $row): GameCharacterData
    {
        if (! is_object($row)) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::SourceUnavailable,
                'The TFS character database returned an unreadable row.',
            );
        }

        $publicVocation = $this->publicVocations->presentationFor((string) ($row->vocation ?? ''));

        return new GameCharacterData(
            externalCharacterId: (string) ($row->id ?? ''),
            externalAccountId: (string) ($row->account_id ?? ''),
            name: (string) ($row->name ?? ''),
            level: (int) ($row->level ?? -1),
            experience: (string) ($row->experience ?? ''),
            vocationKey: (string) ($row->vocation ?? ''),
            sexKey: TfsCharacterSchemaProfile::sexKey((int) ($row->sex ?? -1)),
            visible: (int) ($row->deleted ?? 0) === 0
                && (int) ($row->deletion ?? 0) === 0
                && (int) ($row->hide_char ?? 0) === 0,
            privileged: TfsCharacterSchemaProfile::isPrivileged((int) ($row->group_id ?? 0)),
            lastLoginAt: $this->timestamp((int) ($row->lastlogin ?? 0)),
            lastLogoutAt: $this->timestamp((int) ($row->lastlogout ?? 0)),
            vocationName: $publicVocation->name,
            vocationGroupKey: $publicVocation->groupKey,
            vocationGroupName: $publicVocation->groupName,
        );
    }

    /** Treat the engine's zero timestamp sentinel as an absent event. */
    private function timestamp(int $timestamp): ?DateTimeImmutable
    {
        return $timestamp > 0 ? new DateTimeImmutable('@'.$timestamp) : null;
    }

    /** Reject a cursor that cannot be used as a non-negative TFS player id. */
    private function cursorCharacterId(?GameSyncCursorData $cursor): ?int
    {
        if ($cursor === null) {
            return null;
        }

        $characterId = filter_var($cursor->value, FILTER_VALIDATE_INT);

        if ($characterId === false || $characterId < 0) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::DriverApiIncompatible,
                'The supplied character cursor is not a valid TFS player identifier.',
            );
        }

        return $characterId;
    }
}
