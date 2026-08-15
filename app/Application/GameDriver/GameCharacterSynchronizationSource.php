<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterDeltaReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterProjectionWriterInterface;
use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncMode;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class GameCharacterSynchronizationSource
{
    public function __construct(
        private ResolveActiveGameDriver $driverResolver,
        private GameDriverConfiguration $configuration,
        private GameSyncBatchValidator $batchValidator,
    ) {}

    /**
     * Resolve a driver reader whose declared capability exactly matches the requested synchronization mode.
     *
     * @return array{
     *     GameDriverInterface,
     *     GameCharacterBulkReaderInterface|GameCharacterDeltaReaderInterface
     * }
     */
    public function resolveReader(GameSyncMode $mode): array
    {
        $driver = $this->driverResolver->resolve();

        if ($driver->descriptor()->key === 'null') {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::DriverDisabled,
                'Game driver integration is disabled.',
            );
        }

        if ($mode === GameSyncMode::Bulk) {
            $this->assertCapability($driver, GameDriverCapability::CharacterBulkRead, $mode);

            if ($driver instanceof GameCharacterBulkReaderInterface) {
                return [$driver, $driver];
            }

            $this->incompatibleReader();
        }

        if ($mode === GameSyncMode::Delta) {
            $this->assertCapability($driver, GameDriverCapability::CharacterDeltaRead, $mode);

            if ($driver instanceof GameCharacterDeltaReaderInterface) {
                return [$driver, $driver];
            }

            $this->incompatibleReader();
        }

        throw new GameDriverOperationException(
            GameDriverFailureCategory::ConfigurationInvalid,
            'Character synchronization mode must be bulk or delta.',
        );
    }

    /**
     * Read and validate every bounded batch while delegating comparison or persistence to a projection.
     *
     * @return array{GameSyncCursorData|null, int, int, int}
     */
    public function consume(
        GameCharacterBulkReaderInterface|GameCharacterDeltaReaderInterface $reader,
        GameSyncMode $mode,
        GameSyncContextData $context,
        ?GameSyncCursorData $cursor,
        GameCharacterProjectionWriterInterface $projection,
    ): array {
        $read = $created = $updated = 0;
        $seenCursors = [];

        do {
            $batch = $this->readBatch($reader, $mode, $cursor);
            $this->batchValidator->characterBatch($batch, $cursor, $this->configuration->batchSize());
            $projectionResult = $projection->writeBatch($context, $batch->characters);
            $read += count($batch->characters);
            $created += $projectionResult->created;
            $updated += $projectionResult->updated;
            $cursor = $batch->nextCursor;

            if ($cursor !== null && isset($seenCursors[$cursor->value])) {
                throw new GameDriverOperationException(
                    GameDriverFailureCategory::DriverApiIncompatible,
                    'The game driver repeated a synchronization cursor.',
                );
            }

            if ($cursor !== null) {
                $seenCursors[$cursor->value] = true;
            }
        } while (! $batch->complete);

        return [$cursor, $read, $created, $updated];
    }

    private function readBatch(
        GameCharacterBulkReaderInterface|GameCharacterDeltaReaderInterface $reader,
        GameSyncMode $mode,
        ?GameSyncCursorData $cursor,
    ): GameCharacterBatchData {
        if ($mode === GameSyncMode::Bulk && $reader instanceof GameCharacterBulkReaderInterface) {
            return $reader->readCharacterBulkBatch($cursor, $this->configuration->batchSize());
        }

        if ($mode === GameSyncMode::Delta && $reader instanceof GameCharacterDeltaReaderInterface) {
            return $reader->readCharacterDeltaBatch($cursor, $this->configuration->batchSize());
        }

        $this->incompatibleReader();
    }

    private function assertCapability(
        GameDriverInterface $driver,
        GameDriverCapability $capability,
        GameSyncMode $mode,
    ): void {
        if (! $driver->descriptor()->supports($capability)) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::CapabilityNotSupported,
                "The configured game driver does not support {$mode->value} character synchronization.",
            );
        }
    }

    private function incompatibleReader(): never
    {
        throw new GameDriverOperationException(
            GameDriverFailureCategory::DriverApiIncompatible,
            'The game driver capability declaration does not match its implemented interfaces.',
        );
    }
}
