<?php

declare(strict_types=1);

namespace Tests\Contracts\GameDriver;

use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterDeltaReaderInterface;
use App\Application\GameDriver\Contracts\GameDriverSchemaInspectorInterface;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface;
use App\Application\GameDriver\GameDriverContractValidator;
use App\Domain\GameAccount\Contracts\GameAccountBulkReaderInterface;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use Tests\TestCase;

abstract class GameDriverContractTestCase extends TestCase
{
    abstract protected function driver(): GameDriverInterface;

    public function test_driver_descriptor_and_capabilities_satisfy_core_contract(): void
    {
        $driver = $this->driver();

        $this->app->make(GameDriverContractValidator::class)->validate(
            $driver,
            $driver->descriptor()->key,
        );

        $this->assertSame(GameDriverApiVersion::CURRENT, $driver->descriptor()->apiVersion);
        $this->assertNotSame('', $driver->descriptor()->profile);
        $this->assertNotSame('', $driver->descriptor()->packageName);
    }

    public function test_driver_returns_bounded_terminal_batches_for_supported_readers(): void
    {
        $driver = $this->driver();
        $limit = 10;

        if ($driver instanceof GameCharacterBulkReaderInterface) {
            $batch = $driver->readCharacterBulkBatch(null, $limit);
            $this->assertLessThanOrEqual($limit, count($batch->characters));
            $this->assertTrue($batch->complete || $batch->nextCursor !== null);
        }

        if ($driver instanceof GameCharacterDeltaReaderInterface) {
            $batch = $driver->readCharacterDeltaBatch(null, $limit);
            $this->assertLessThanOrEqual($limit, count($batch->characters));
            $this->assertTrue($batch->complete || $batch->nextCursor !== null);
        }

        if ($driver instanceof GameOnlineSnapshotReaderInterface) {
            $batch = $driver->readOnlineSnapshotBatch(null, $limit);
            $this->assertLessThanOrEqual($limit, count($batch->characters));
            $this->assertTrue($batch->complete || $batch->nextCursor !== null);
        }

        if ($driver instanceof GameAccountBulkReaderInterface) {
            $batch = $driver->readGameAccountBulkBatch(null, $limit);
            $this->assertLessThanOrEqual($limit, count($batch->accounts));
            $this->assertTrue($batch->complete || $batch->nextCursor !== null);
        }
    }

    public function test_account_bulk_reader_returns_neutral_identifiable_records(): void
    {
        $driver = $this->driver();

        if (! $driver instanceof GameAccountBulkReaderInterface) {
            $this->addToAssertionCount(1);

            return;
        }

        $identifiers = [];

        foreach ($driver->readGameAccountBulkBatch(null, 10)->accounts as $account) {
            $this->assertNotSame('', $account->externalAccountId);
            $this->assertNotSame('', $account->nickname);
            $this->assertArrayNotHasKey($account->externalAccountId, $identifiers);
            $identifiers[$account->externalAccountId] = true;
        }
    }

    public function test_schema_inspection_returns_only_bounded_operator_safe_codes(): void
    {
        $driver = $this->driver();

        if (! $driver instanceof GameDriverSchemaInspectorInterface) {
            $this->addToAssertionCount(1);

            return;
        }

        $result = $driver->inspectGameSchema();

        $this->assertNotSame('', $result->profile);
        $this->assertLessThanOrEqual(64, count($result->issueCodes));

        foreach ($result->issueCodes as $issueCode) {
            $this->assertMatchesRegularExpression('/^[a-z0-9._-]{1,64}$/', $issueCode);
        }
    }
}
