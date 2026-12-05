<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameOnlineCharacterData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsPublicVocationPolicyInterface;
use Laac\TfsGameDriver\TfsCharacterRowMapper;
use LogicException;
use Throwable;

/**
 * Freeze MEMORY membership before returning the first batch.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class NekiroTfsOnlineSnapshotReader
{
    /** @var list<object>|null */
    private ?array $rows = null;

    private ?DateTimeImmutable $observedAt = null;

    private int $expectedOffset = 0;

    public function __construct(
        private readonly TfsCharacterSchemaProfileInterface $schema,
        private readonly TfsPublicVocationPolicyInterface $vocations,
        private readonly TfsCharacterRowMapper $mapper,
        private readonly int $maximumCharacters,
    ) {}

    /** Return pages from the captured source, never rereading live membership between pages. */
    public function read(Connection $connection, ?GameSyncCursorData $cursor, int $limit): GameOnlineBatchData
    {
        if ($limit < 1 || $limit > 5_000) {
            $this->invalidCursor();
        }

        if ($cursor === null) {
            $this->rows = null;
            $this->expectedOffset = 0;
            $this->capture($connection);
        }

        $offset = $this->offset($cursor);

        $slice = array_slice($this->rows ?? [], $offset, $limit);
        $items = [];

        foreach ($slice as $row) {
            $items[] = new GameOnlineCharacterData($this->mapper->map($row), $this->observationTime());
        }

        $this->expectedOffset = $offset + count($slice);
        $complete = $this->expectedOffset >= count($this->rows ?? []);

        if ($complete) {
            $this->rows = null;
        }

        return new GameOnlineBatchData(
            $items, $complete ? null : new GameSyncCursorData((string) $this->expectedOffset), $complete,
        );
    }

    /** A left join makes orphan membership visible as an invalid row instead of silently losing it. */
    private function capture(Connection $connection): void
    {
        $this->vocations->ensureIsValid();
        $columns = array_map(static fn (string $column): string => 'players.'.$column, $this->schema->readColumns());
        $this->observedAt = new DateTimeImmutable('now');

        try {
            $rows = $this->members($connection, $columns)
                ->limit($this->maximumCharacters + 1)->get()->all();
        } catch (Throwable $exception) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::SourceUnavailable, 'The online source is unavailable.', $exception,
            );
        }

        if (count($rows) > $this->maximumCharacters) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::SourceUnavailable, 'The online source exceeds the configured safety limit.',
            );
        }

        $this->rows = array_values($rows);
    }

    /** @param list<string> $columns */
    protected function members(Connection $connection, array $columns): Builder
    {
        return $connection->table('players_online')
            ->leftJoin('players', 'players.id', '=', 'players_online.player_id')
            ->select($columns)->orderBy('players_online.player_id');
    }

    private function observationTime(): DateTimeImmutable
    {
        return $this->observedAt ?? throw new LogicException('Online observation has not started.');
    }

    /** Only accept the next offset issued by this reader instance for its captured result. */
    private function offset(?GameSyncCursorData $cursor): int
    {
        $offset = $cursor === null ? 0 : filter_var($cursor->value, FILTER_VALIDATE_INT);

        if ($this->rows === null || $offset === false || $offset !== $this->expectedOffset) {
            $this->invalidCursor();
        }

        return $offset;
    }

    private function invalidCursor(): never
    {
        throw new GameDriverOperationException(
            GameDriverFailureCategory::DriverApiIncompatible, 'The online cursor or batch limit is invalid.',
        );
    }
}
