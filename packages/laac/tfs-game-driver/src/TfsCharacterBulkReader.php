<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Illuminate\Database\Connection;
use Laac\TfsGameDriver\Contracts\TfsAccountVisibilityProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterSkillProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsPublicVocationPolicyInterface;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class TfsCharacterBulkReader
{
    public function __construct(
        private TfsCharacterSchemaProfileInterface $schema,
        private TfsPublicVocationPolicyInterface $publicVocations,
        private TfsCharacterRowMapper $mapper,
        private ?TfsCharacterSkillProfileInterface $skills = null,
    ) {}

    /** Read one bounded keyset page without selecting credentials or engine-private character state. */
    public function read(
        Connection $connection,
        ?GameSyncCursorData $cursor,
        int $limit,
        ?string $accountId = null,
    ): GameCharacterBatchData {
        $this->publicVocations->ensureIsValid();
        $afterId = $this->cursorCharacterId($cursor);

        try {
            $query = $connection->table('players')
                ->select(array_values(array_unique([
                    ...$this->schema->readColumns(), ...($this->skills?->readColumns() ?? []),
                ])))
                ->orderBy('id')->limit($limit);
            if ($afterId !== null) {
                $query->where('id', '>', $afterId);
            }
            if ($accountId !== null) {
                $query->where('account_id', $accountId);
            }
            if ($this->schema instanceof TfsAccountVisibilityProfileInterface
                && $connection->getSchemaBuilder()->hasTable('accounts')) {
                $query->selectSub($connection->table('accounts')->select($this->schema->accountTypeColumn())
                    ->whereColumn('accounts.id', 'players.account_id'), 'account_type');
            }
            $rows = $query->get()->all();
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

        return $this->mapper->map($row, $this->skills?->skills($row));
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
