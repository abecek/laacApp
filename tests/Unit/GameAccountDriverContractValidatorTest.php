<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameAccountDriverContractValidator;
use App\Domain\GameAccount\Contracts\GameAccountBulkReaderInterface;
use App\Domain\GameAccount\GameAccountBatchData;
use App\Domain\GameAccount\GameAccountCursorData;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Tests\TestCase;

class GameAccountDriverContractValidatorTest extends TestCase
{
    private GameAccountDriverContractValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new GameAccountDriverContractValidator;
    }

    public function test_driver_declaring_and_implementing_bulk_account_read_is_accepted(): void
    {
        $this->validator->validate($this->readerDriver([GameDriverCapability::AccountBulkRead]));

        $this->addToAssertionCount(1);
    }

    public function test_driver_declaring_bulk_account_read_without_the_interface_is_rejected(): void
    {
        $this->assertRejects($this->plainDriver([GameDriverCapability::AccountBulkRead]));
    }

    public function test_driver_implementing_bulk_account_read_without_declaring_it_is_rejected(): void
    {
        $this->assertRejects($this->readerDriver([]));
    }

    public function test_driver_with_neither_the_capability_nor_the_interface_is_accepted(): void
    {
        $this->validator->validate($this->plainDriver([]));

        $this->addToAssertionCount(1);
    }

    private function assertRejects(GameDriverInterface $driver): void
    {
        try {
            $this->validator->validate($driver);
            $this->fail('Expected the mismatched account capability to be rejected.');
        } catch (GameDriverOperationException $exception) {
            $this->assertSame(GameDriverFailureCategory::DriverApiIncompatible, $exception->failureCategory);
        }
    }

    /** @param list<GameDriverCapability> $capabilities */
    private function plainDriver(array $capabilities): GameDriverInterface
    {
        return new class($capabilities) implements GameDriverInterface
        {
            /** @param list<GameDriverCapability> $capabilities */
            public function __construct(private readonly array $capabilities) {}

            public function descriptor(): GameDriverDescriptor
            {
                return new GameDriverDescriptor(
                    key: 'contract-stub',
                    name: 'Contract stub driver',
                    packageName: 'built-in',
                    version: '1.0.0',
                    apiVersion: GameDriverApiVersion::CURRENT,
                    profile: 'stub-v1',
                    capabilities: $this->capabilities,
                );
            }
        };
    }

    /** @param list<GameDriverCapability> $capabilities */
    private function readerDriver(array $capabilities): GameDriverInterface
    {
        return new class($capabilities) implements GameAccountBulkReaderInterface, GameDriverInterface
        {
            /** @param list<GameDriverCapability> $capabilities */
            public function __construct(private readonly array $capabilities) {}

            public function descriptor(): GameDriverDescriptor
            {
                return new GameDriverDescriptor(
                    key: 'contract-stub',
                    name: 'Contract stub driver',
                    packageName: 'built-in',
                    version: '1.0.0',
                    apiVersion: GameDriverApiVersion::CURRENT,
                    profile: 'stub-v1',
                    capabilities: $this->capabilities,
                );
            }

            public function readGameAccountBulkBatch(
                ?GameAccountCursorData $cursor,
                int $limit,
            ): GameAccountBatchData {
                return new GameAccountBatchData([], null, true);
            }
        };
    }
}
