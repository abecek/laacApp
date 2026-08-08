<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\GameAccountBatchValidator;
use App\Domain\GameAccount\GameAccountBatchData;
use App\Domain\GameAccount\GameAccountCursorData;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountImportRecordData;
use Tests\TestCase;

class GameAccountBatchValidatorTest extends TestCase
{
    private GameAccountBatchValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new GameAccountBatchValidator;
    }

    public function test_bounded_terminal_batch_is_accepted(): void
    {
        $this->validator->accountBatch(
            new GameAccountBatchData([$this->account('1', 'Alpha')], null, true),
            null,
            10,
        );

        $this->addToAssertionCount(1);
    }

    public function test_advancing_non_terminal_batch_is_accepted(): void
    {
        $this->validator->accountBatch(
            new GameAccountBatchData([$this->account('2', 'Bravo')], new GameAccountCursorData('2'), false),
            new GameAccountCursorData('1'),
            10,
        );

        $this->addToAssertionCount(1);
    }

    public function test_batch_larger_than_the_requested_limit_is_rejected(): void
    {
        $this->assertRejects(new GameAccountBatchData(
            [$this->account('1', 'Alpha'), $this->account('2', 'Bravo')],
            null,
            true,
        ), null, 1);
    }

    public function test_non_terminal_batch_without_a_cursor_is_rejected(): void
    {
        $this->assertRejects(new GameAccountBatchData([$this->account('1', 'Alpha')], null, false), null, 10);
    }

    public function test_non_terminal_batch_repeating_the_current_cursor_is_rejected(): void
    {
        $this->assertRejects(
            new GameAccountBatchData([$this->account('1', 'Alpha')], new GameAccountCursorData('7'), false),
            new GameAccountCursorData('7'),
            10,
        );
    }

    public function test_blank_external_identifier_is_rejected(): void
    {
        $this->assertRejects(new GameAccountBatchData([$this->account('', 'Alpha')], null, true), null, 10);
    }

    public function test_blank_nickname_is_rejected(): void
    {
        $this->assertRejects(new GameAccountBatchData([$this->account('1', '')], null, true), null, 10);
    }

    public function test_duplicate_external_identifier_within_a_batch_is_rejected(): void
    {
        $this->assertRejects(new GameAccountBatchData(
            [$this->account('1', 'Alpha'), $this->account('1', 'Bravo')],
            null,
            true,
        ), null, 10);
    }

    private function assertRejects(
        GameAccountBatchData $batch,
        ?GameAccountCursorData $currentCursor,
        int $limit,
    ): void {
        try {
            $this->validator->accountBatch($batch, $currentCursor, $limit);
            $this->fail('Expected the invalid account batch to be rejected.');
        } catch (GameAccountOperationException $exception) {
            $this->assertSame(GameAccountFailureCategory::DriverApiIncompatible, $exception->failureCategory);
        }
    }

    private function account(string $externalAccountId, string $nickname): GameAccountImportRecordData
    {
        return new GameAccountImportRecordData($externalAccountId, $nickname, 'player@example.com', false);
    }
}
