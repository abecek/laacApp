<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Contracts\GameDeathSnapshotReaderInterface;
use App\Application\GameDriver\Data\GameCharacterDeathData;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Infrastructure\GameDriver\DatabaseGameDeathProjectionWriter;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

final readonly class GameDeathSnapshotConsumer
{
    public function __construct(
        private GameDeathsConfiguration $config,
        private DatabaseGameDeathProjectionWriter $projection,
    ) {}

    /**
     * Use identical bounds and validation for previews and real runs; only real runs stage batches.
     *
     * @throws GameDriverOperationException When the source fails or violates the death snapshot contract.
     * @throws InvalidArgumentException When the snapshot configuration is invalid.
     * @throws QueryException When staging fails.
     */
    public function consume(GameDeathSnapshotReaderInterface $reader, ?GameSyncContextData $context, int &$read): void
    {
        $limit = $this->config->snapshotLimit();
        $maximum = GameDeathsConfiguration::MAXIMUM_SNAPSHOT_ROWS;
        $perCharacter = GameDeathsConfiguration::PER_CHARACTER_HISTORY;
        $batch = $victimCounts = [];
        $previousTime = PHP_INT_MAX;
        foreach ($reader->readDeathSnapshot($limit, $perCharacter, $maximum) as $death) {
            $read++;
            $time = $death->diedAt->getTimestamp();
            $count = ($victimCounts[$death->externalCharacterId] ?? 0) + 1;
            $victimCounts[$death->externalCharacterId] = $count;
            $this->validateRow($death, $read, $previousTime, $count, $limit);
            $previousTime = $time;
            if ($context !== null) {
                $batch[] = $death;
                if (count($batch) === 500) {
                    $this->projection->stage($context, $batch);
                    $batch = [];
                }
            }
        }
        if ($context !== null && $batch !== []) {
            $this->projection->stage($context, $batch);
        }
    }

    /** @throws GameDriverOperationException When ordering, window membership, or row values are invalid. */
    private function validateRow(
        GameCharacterDeathData $death,
        int $read,
        int $previousTime,
        int $victimCount,
        int $limit,
    ): void {
        if ($read > GameDeathsConfiguration::MAXIMUM_SNAPSHOT_ROWS
            || $death->diedAt->getTimestamp() > $previousTime || ! $this->valid($death)) {
            $this->invalidSnapshot();
        }
        if ($death->inGlobalWindow !== ($read <= $limit)
            || (! $death->inGlobalWindow && $victimCount > GameDeathsConfiguration::PER_CHARACTER_HISTORY)) {
            $this->invalidSnapshot();
        }
    }

    /** Reject malformed rows before a write; an empty attacker name means unknown. */
    private function valid(GameCharacterDeathData $death): bool
    {
        $time = $death->diedAt->getTimestamp();

        return trim($death->externalCharacterId) !== '' && mb_strlen($death->externalCharacterId) <= 128
            && preg_match('/[\x00-\x1f\x7f]/', $death->externalCharacterId) !== 1
            && $time > 0 && $time <= 253_402_300_799
            && $death->level >= 1 && $death->level <= 4_294_967_295 && $this->validKillerName($death->killerName);
    }

    /** Keep source text bounded and safe to store, including an empty name for an unknown attacker. */
    private function validKillerName(string $name): bool
    {
        return mb_check_encoding($name, 'UTF-8') && mb_strlen($name) <= 255
            && preg_match('/[\x00-\x1f\x7f]/', $name) !== 1;
    }

    /** @throws GameDriverOperationException Always, to reject incomplete or malformed snapshots. */
    private function invalidSnapshot(): never
    {
        throw new GameDriverOperationException(
            GameDriverFailureCategory::DriverApiIncompatible,
            'The death snapshot is invalid or exceeds its safety limits.',
        );
    }
}
