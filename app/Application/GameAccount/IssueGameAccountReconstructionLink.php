<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Data\CreatedGameAccountReconstructionToken;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\GameAccount\GameAccountReconstruction;
use Illuminate\Database\DatabaseManager;
use Throwable;

/** Atomically validate a reconstruction candidate, rotate its token, and record the delivery attempt. */
final readonly class IssueGameAccountReconstructionLink
{
    public function __construct(
        private CreateGameAccountReconstructionToken $tokens,
        private DatabaseManager $database,
    ) {}

    /**
     * @param  list<GameAccountReconstructionStatus>  $allowedStatuses
     *
     * @throws GameAccountOperationException
     * @throws Throwable
     */
    public function issue(
        GameAccountReconstruction $record,
        array $allowedStatuses,
    ): CreatedGameAccountReconstructionToken {
        return $this->database->connection('app')->transaction(function () use (
            $record,
            $allowedStatuses,
        ): CreatedGameAccountReconstructionToken {
            $locked = GameAccountReconstruction::query()->lockForUpdate()->findOrFail($record->getKey());

            if ($locked->email_normalized === null) {
                throw new GameAccountOperationException(
                    GameAccountFailureCategory::AccountLinkMissing,
                    'This engine account has no usable contact address.',
                );
            }

            if (! in_array($locked->status, $allowedStatuses, true)) {
                throw new GameAccountOperationException(
                    GameAccountFailureCategory::AccountLinkMissing,
                    'This reconstruction is not eligible for link delivery.',
                );
            }

            $created = $this->tokens->create($locked);
            $locked->forceFill([
                'status' => GameAccountReconstructionStatus::LinkSent,
                'link_sent_at' => now(),
                'link_send_count' => $locked->link_send_count + 1,
            ])->save();
            $record->setRawAttributes($locked->getAttributes(), true);

            return $created;
        });
    }
}
