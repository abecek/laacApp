<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameDriver\Contracts\GameOnlineProjectionWriterInterface;
use App\Application\GameDriver\Data\GameProjectionBatchResultData;
use App\Application\GameDriver\Data\GameSyncContextData;

final class RecordingGameOnlineProjectionWriter implements GameOnlineProjectionWriterInterface
{
    /** @var list<string> */
    public array $events = [];

    public int $missing = 0;

    public function beginSnapshot(GameSyncContextData $context): void
    {
        $this->events[] = 'begin';
    }

    public function writeSnapshotBatch(
        GameSyncContextData $context,
        array $characters,
    ): GameProjectionBatchResultData {
        $this->events[] = 'write:'.count($characters);

        return new GameProjectionBatchResultData(count($characters), 0);
    }

    public function publishSnapshot(GameSyncContextData $context): int
    {
        $this->events[] = 'publish';

        return $this->missing;
    }

    public function abortSnapshot(GameSyncContextData $context): void
    {
        $this->events[] = 'abort';
    }
}
