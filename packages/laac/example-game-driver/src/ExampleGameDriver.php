<?php

declare(strict_types=1);

namespace Laac\ExampleGameDriver;

use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterDeltaReaderInterface;
use App\Application\GameDriver\Contracts\GameDriverSchemaInspectorInterface;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface;
use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameSchemaValidationResultData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;

/**
 * Empty development driver that proves package discovery and public-contract compatibility without engine SQL.
 */
final readonly class ExampleGameDriver implements GameCharacterBulkReaderInterface, GameCharacterDeltaReaderInterface, GameDriverInterface, GameDriverSchemaInspectorInterface, GameOnlineSnapshotReaderInterface
{
    public function __construct(private string $configuredProfile) {}

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor(
            key: 'example',
            name: 'LAAC example game driver',
            packageName: 'laac/example-game-driver',
            version: '1.0.0',
            apiVersion: GameDriverApiVersion::CURRENT,
            profile: $this->configuredProfile === 'auto' ? 'example-v1' : $this->configuredProfile,
            capabilities: [
                GameDriverCapability::CharacterBulkRead,
                GameDriverCapability::CharacterDeltaRead,
                GameDriverCapability::OnlineSnapshotRead,
            ],
        );
    }

    public function inspectGameSchema(): GameSchemaValidationResultData
    {
        return new GameSchemaValidationResultData(
            compatible: true,
            profile: $this->descriptor()->profile,
            fingerprint: hash('sha256', 'laac-example-game-driver-v1'),
        );
    }

    public function readCharacterBulkBatch(
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameCharacterBatchData {
        return new GameCharacterBatchData([], null, true);
    }

    public function readCharacterDeltaBatch(
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameCharacterBatchData {
        return new GameCharacterBatchData([], null, true);
    }

    public function readOnlineSnapshotBatch(
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameOnlineBatchData {
        return new GameOnlineBatchData([], null, true);
    }
}
