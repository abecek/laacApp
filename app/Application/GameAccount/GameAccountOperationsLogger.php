<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Exceptions\AccountMakerSetupException;
use App\Application\Logging\Abstracts\DomainActivityLogger;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountOperationType;

final class GameAccountOperationsLogger extends DomainActivityLogger
{
    /** Report setup failures even when provisioning stopped before a journal entry existed. */
    public function setupFailed(AccountMakerSetupException $exception): void
    {
        $this->error('game_account.setup_failed', [
            'exceptionClass' => $exception::class,
            'failureCategory' => $exception->failureCategory->value,
            'message' => $exception->getMessage(),
        ]);
    }

    public function started(
        string $operationId,
        ?int $userId,
        string $serverKey,
        string $driverKey,
        string $driverProfile,
        GameAccountOperationType $type,
    ): void {
        $context = [
            'gameAccountOperationId' => $operationId,
            'serverKey' => $serverKey,
            'driverKey' => $driverKey,
            'driverProfile' => $driverProfile,
            'operationType' => $type->value,
        ];

        if ($userId !== null) {
            $context['userId'] = $userId;
        }

        $this->info('game_account.operation_started', $context);
    }

    public function completed(string $operationId, int $userId, GameAccountOperationType $type, int $durationMs): void
    {
        $this->info('game_account.operation_completed', [
            'gameAccountOperationId' => $operationId,
            'userId' => $userId,
            'operationType' => $type->value,
            'durationMs' => $durationMs,
        ]);
    }

    public function failed(
        string $operationId,
        ?int $userId,
        GameAccountOperationType $type,
        GameAccountFailureCategory $category,
        int $durationMs,
        string $exceptionClass,
    ): void {
        $context = [
            'gameAccountOperationId' => $operationId,
            'operationType' => $type->value,
            'failureCategory' => $category->value,
            'durationMs' => $durationMs,
            'exceptionClass' => $exceptionClass,
        ];

        if ($userId !== null) {
            $context['userId'] = $userId;
        }

        $this->error('game_account.operation_failed', $context);
    }

    /**
     * Record one completed reconstruction import sweep.
     *
     * Counters only: engine account identifiers and addresses stay out of the operations log, because a
     * legacy import touches the whole player base at once.
     */
    public function reconstructionImportCompleted(
        string $serverKey,
        string $driverKey,
        string $driverProfile,
        bool $dryRun,
        int $read,
        int $requiresAttention,
        int $durationMs,
    ): void {
        $this->info('game_account.reconstruction_import_completed', [
            'serverKey' => $serverKey,
            'driverKey' => $driverKey,
            'driverProfile' => $driverProfile,
            'dryRun' => $dryRun,
            'accountsRead' => $read,
            'requiresAttention' => $requiresAttention,
            'durationMs' => $durationMs,
        ]);
    }

    /**
     * Record a reconstruction that changed the engine password but produced no LAAC identity.
     *
     * Nothing else can detect this state, so it is the operator's only recovery signal and is written at
     * error level with identifiers only.
     */
    public function reconstructionPartialCommit(
        string $operationId,
        int $reconstructionId,
        string $serverKey,
        string $exceptionClass,
    ): void {
        $this->error('game_account.reconstruction_partial_commit', [
            'gameAccountOperationId' => $operationId,
            'gameAccountReconstructionId' => $reconstructionId,
            'serverKey' => $serverKey,
            'exceptionClass' => $exceptionClass,
        ]);
    }

    /** Record one bounded reconstruction link delivery run. */
    public function reconstructionLinksSent(
        string $serverKey,
        int $selected,
        int $sent,
        int $failed,
        int $expired,
        int $durationMs,
    ): void {
        $this->info('game_account.reconstruction_links_sent', [
            'serverKey' => $serverKey,
            'selected' => $selected,
            'sent' => $sent,
            'failed' => $failed,
            'expiredSwept' => $expired,
            'durationMs' => $durationMs,
        ]);
    }

    protected function channelName(): string
    {
        return 'game_account_operations';
    }

    protected function loggerName(): string
    {
        return 'GAME_ACCOUNT_OPERATIONS_LOGGER';
    }
}
