<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface as BulkReader;
use App\Application\GameDriver\Contracts\GameCharacterDeltaReaderInterface as DeltaReader;
use App\Application\GameDriver\Contracts\GameDriverSchemaInspectorInterface as SchemaInspector;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface as OnlineReader;
use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameSchemaValidationResultData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameDriver\GameDriverFailureCategory;

final class FakeGameDriver implements BulkReader, DeltaReader, GameDriverInterface, OnlineReader, SchemaInspector
{
    /** @var list<GameCharacterBatchData> */
    public array $bulkBatches = [];

    /** @var list<GameCharacterBatchData> */
    public array $deltaBatches = [];

    /** @var list<GameOnlineBatchData> */
    public array $onlineBatches = [];

    /** @var list<string|null> */
    public array $receivedDeltaCursors = [];

    public ?int $failBulkCall = null;

    public ?int $failOnlineCall = null;

    private int $bulkCall = 0;

    private int $deltaCall = 0;

    private int $onlineCall = 0;

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor(
            key: 'fake',
            name: 'Fake game driver',
            packageName: 'built-in',
            version: '1.0.0',
            apiVersion: GameDriverApiVersion::CURRENT,
            profile: 'fake-v1',
            capabilities: [
                GameDriverCapability::CharacterBulkRead,
                GameDriverCapability::CharacterDeltaRead,
                GameDriverCapability::OnlineSnapshotRead,
            ],
        );
    }

    public function inspectGameSchema(): GameSchemaValidationResultData
    {
        return new GameSchemaValidationResultData(true, 'fake-v1', hash('sha256', 'fake-v1'));
    }

    public function readCharacterBulkBatch(
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameCharacterBatchData {
        $this->bulkCall++;

        if ($this->failBulkCall === $this->bulkCall) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::SourceUnavailable,
                'The fake game source became unavailable.',
            );
        }

        return $this->bulkBatches[$this->bulkCall - 1] ?? new GameCharacterBatchData([], null, true);
    }

    public function readCharacterDeltaBatch(
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameCharacterBatchData {
        $this->receivedDeltaCursors[] = $cursor?->value;
        $this->deltaCall++;

        return $this->deltaBatches[$this->deltaCall - 1] ?? new GameCharacterBatchData([], null, true);
    }

    public function readOnlineSnapshotBatch(
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameOnlineBatchData {
        $this->onlineCall++;

        if ($this->failOnlineCall === $this->onlineCall) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::SourceUnavailable,
                'The fake online source became unavailable.',
            );
        }

        return $this->onlineBatches[$this->onlineCall - 1] ?? new GameOnlineBatchData([], null, true);
    }
}
