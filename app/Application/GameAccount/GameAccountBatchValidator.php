<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Domain\GameAccount\GameAccountBatchData;
use App\Domain\GameAccount\GameAccountCursorData;
use App\Domain\GameAccount\GameAccountFailureCategory;

final class GameAccountBatchValidator
{
    /**
     * Reject an account batch that could loop forever, exceed operator bounds, or carry unusable rows.
     *
     * This mirrors the synchronization batch guard but raises a game-account failure so the import
     * command renders the same sanitized category as the rest of the game:accounts commands.
     * Cross-batch cursor repetition stays with the caller, which is the only place that can see the
     * whole run.
     */
    public function accountBatch(
        GameAccountBatchData $batch,
        ?GameAccountCursorData $currentCursor,
        int $limit,
    ): void {
        if (count($batch->accounts) > $limit) {
            $this->invalidBatch();
        }

        if (! $batch->complete
            && ($batch->nextCursor === null || $batch->nextCursor->value === $currentCursor?->value)) {
            $this->invalidBatch();
        }

        $identifiers = [];

        foreach ($batch->accounts as $account) {
            if ($account->externalAccountId === '' || $account->nickname === '') {
                $this->invalidBatch();
            }

            if (isset($identifiers[$account->externalAccountId])) {
                $this->invalidBatch();
            }

            $identifiers[$account->externalAccountId] = true;
        }
    }

    private function invalidBatch(): never
    {
        throw new GameAccountOperationException(
            GameAccountFailureCategory::DriverApiIncompatible,
            'The game driver returned an invalid account batch.',
        );
    }
}
