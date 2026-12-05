<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameDriver\Data\GameCharacterDeathData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Throwable;

class NekiroTfsDeathSnapshotReader
{
    public const array COLUMNS = ['player_id', 'time', 'level', 'killed_by', 'is_player'];

    private const string GLOBAL_ORDER = 'time DESC, player_id DESC, level DESC, killed_by DESC, is_player DESC';

    /**
     * Rank both windows in one consistent statement and keep overlapping rows once without deduplicating deaths.
     *
     * @return iterable<GameCharacterDeathData>
     *
     * @throws GameDriverOperationException When the source cannot supply a complete, valid snapshot.
     */
    public function read(Connection $source, int $globalLimit, int $perCharacterLimit, int $maximumRows): iterable
    {
        try {
            $global = $this->rankedDeaths($source);
            $ranked = $source->query()->fromSub($global, 'global_deaths')->select('*')
                ->selectRaw('ROW_NUMBER() OVER (PARTITION BY player_id ORDER BY global_rank) AS victim_rank');
            $query = $source->query()->fromSub($ranked, 'ranked_deaths')
                ->where('victim_rank', '<=', $perCharacterLimit)
                ->orWhere('global_rank', '<=', $globalLimit)
                ->orderBy('global_rank')
                ->limit($maximumRows + 1);

            foreach ($query->cursor() as $row) {
                yield $this->map($row, $globalLimit);
            }
        } catch (GameDriverOperationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::SourceUnavailable,
                'The TFS death history could not be read.',
                $exception,
            );
        }
    }

    protected function rankedDeaths(Connection $source): Builder
    {
        return $source->table('player_deaths')->select(self::COLUMNS)
            ->selectRaw('ROW_NUMBER() OVER (ORDER BY '.self::GLOBAL_ORDER.') AS global_rank');
    }

    /**
     * Reject invalid source scalars instead of turning missing data into plausible deaths.
     *
     * @throws GameDriverOperationException When the source row has invalid values.
     */
    private function map(object $row, int $globalLimit): GameCharacterDeathData
    {
        $id = filter_var($row->player_id, FILTER_VALIDATE_INT);
        $time = filter_var($row->time, FILTER_VALIDATE_INT);
        $level = filter_var($row->level, FILTER_VALIDATE_INT);
        $isPlayer = (string) $row->is_player;
        if (! $this->validNumbers($id, $time, $level) || ! in_array($isPlayer, ['0', '1'], true)) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::DriverApiIncompatible,
                'The TFS source returned an invalid character death.',
            );
        }

        return new GameCharacterDeathData(
            (string) $id,
            new DateTimeImmutable('@'.$time),
            (int) $level,
            (string) $row->killed_by,
            $isPlayer === '1',
            (int) $row->global_rank <= $globalLimit,
        );
    }

    /** Bound Unix time to the local SQL DATETIME range. */
    private function validNumbers(int|false $id, int|false $time, int|false $level): bool
    {
        return $id !== false && $id > 0 && $time !== false && $time > 0 && $time <= 253_402_300_799
            && $level !== false && $level >= 1 && $level <= 4_294_967_295;
    }
}
