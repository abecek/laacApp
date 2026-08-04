<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameDriver\Contracts\GameCharacterProjectionWriterInterface;
use App\Application\GameDriver\Data\GameProjectionBatchResultData;
use App\Application\GameDriver\Data\GameSyncContextData;
use RuntimeException;

final class RecordingGameCharacterProjectionWriter implements GameCharacterProjectionWriterInterface
{
    /** @var list<string> */
    public array $events = [];

    public int $missing = 0;

    public ?int $failWriteCall = null;

    private int $writeCall = 0;

    public function begin(GameSyncContextData $context): void
    {
        $this->events[] = 'begin';
    }

    public function writeBatch(GameSyncContextData $context, array $characters): GameProjectionBatchResultData
    {
        $this->writeCall++;
        $this->events[] = 'write:'.count($characters);

        if ($this->failWriteCall === $this->writeCall) {
            throw new RuntimeException('Fixture projection failure.');
        }

        return new GameProjectionBatchResultData(count($characters), 0);
    }

    public function complete(GameSyncContextData $context): int
    {
        $this->events[] = 'complete';

        return $this->missing;
    }

    public function abort(GameSyncContextData $context): void
    {
        $this->events[] = 'abort';
    }
}
