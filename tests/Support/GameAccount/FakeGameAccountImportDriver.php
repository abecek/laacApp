<?php

declare(strict_types=1);

namespace Tests\Support\GameAccount;

use App\Domain\GameAccount\Contracts\GameAccountBulkReaderInterface;
use App\Domain\GameAccount\GameAccountBatchData;
use App\Domain\GameAccount\GameAccountCursorData;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;

/**
 * Declares and implements exactly one capability, because the core contract validator requires strict
 * agreement in both directions.
 */
final class FakeGameAccountImportDriver implements GameAccountBulkReaderInterface, GameDriverInterface
{
    /** @var list<GameAccountBatchData> */
    public array $batches = [];

    /** @var list<string|null> */
    public array $receivedCursors = [];

    private int $call = 0;

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor(
            key: 'fake-accounts',
            name: 'Fake account import driver',
            packageName: 'built-in',
            version: '1.0.0',
            apiVersion: GameDriverApiVersion::CURRENT,
            profile: 'fake-v1',
            capabilities: [GameDriverCapability::AccountBulkRead],
        );
    }

    public function readGameAccountBulkBatch(?GameAccountCursorData $cursor, int $limit): GameAccountBatchData
    {
        $this->receivedCursors[] = $cursor?->value;
        $this->call++;

        return $this->batches[$this->call - 1] ?? new GameAccountBatchData([], null, true);
    }
}
