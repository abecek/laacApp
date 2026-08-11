<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\Admin\RecordAdminUserActivity;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\AdminUser;
use App\Models\GameAccount\GameAccountReconstruction;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * Permanently take one engine account out of the reconstruction flow.
 *
 * Revocation is terminal on purpose: a later import must not resurrect a record an operator has already
 * judged, and any outstanding link stops working immediately.
 */
final readonly class RevokeGameAccountReconstruction
{
    public function __construct(
        private CreateGameAccountReconstructionToken $tokens,
        private RecordAdminUserActivity $activity,
        private DatabaseManager $database,
    ) {}

    /**
     * @throws GameAccountOperationException when the record is already terminal
     * @throws Throwable when the update fails
     */
    public function revoke(AdminUser $actor, GameAccountReconstruction $record): void
    {
        if ($record->status->isTerminal()) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ExternalAccountAlreadyLinked,
                'This reconstruction has already reached a final state.',
            );
        }

        if ($record->status === GameAccountReconstructionStatus::Completing) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::OperationInProgress,
                'This reconstruction is currently being completed.',
            );
        }

        $previousStatus = $record->status;

        $this->database->connection('app')->transaction(function () use ($record, $actor): void {
            $locked = GameAccountReconstruction::query()->lockForUpdate()->findOrFail($record->getKey());

            if ($locked->status === GameAccountReconstructionStatus::Completing) {
                throw new GameAccountOperationException(
                    GameAccountFailureCategory::OperationInProgress,
                    'This reconstruction is currently being completed.',
                );
            }

            if ($locked->status->isTerminal()) {
                throw new GameAccountOperationException(
                    GameAccountFailureCategory::ExternalAccountAlreadyLinked,
                    'This reconstruction has already reached a final state.',
                );
            }

            $this->tokens->revokeActiveTokens($locked);
            $locked->forceFill([
                'status' => GameAccountReconstructionStatus::Revoked,
                'conflict_reason' => null,
                'revoked_at' => now(),
                'revoked_by_admin_user_id' => $actor->getKey(),
            ])->save();
            $record->setRawAttributes($locked->getAttributes(), true);
        });

        $this->activity->record(
            $actor,
            AdminUserActivityType::GameAccountReconstructionRevoked,
            'game_account_reconstruction',
            $record->getKey(),
            [
                'game_account_reconstruction_id' => $record->getKey(),
                'external_account_id' => $record->external_account_id,
                'reconstruction_status' => $previousStatus->value,
            ],
        );
    }
}
