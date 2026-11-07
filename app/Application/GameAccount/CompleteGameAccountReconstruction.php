<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\Exceptions\GameAccountReconstructionLinkExpiredException;
use App\Application\GameAccount\Exceptions\GameAccountReconstructionLinkInvalidException;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\Contracts\GameAccountPasswordUpdaterInterface;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountOperationType;
use App\Domain\GameAccount\GameAccountPasswordChangeRequest;
use App\Domain\GameAccount\GameAccountReconstructionConflict;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\GameAccountReconstructionToken;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use App\Support\Correlation\CorrelationContext;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;

/**
 * Turn a pending engine account into a LAAC identity through a one-time link.
 *
 * The ordering is fail-closed across two independent databases. Every precondition is re-checked at the
 * moment of use, the operation journal is committed before the engine write, and the LAAC identity is
 * created only after the engine accepted the new credential. Using the link is treated as proof that the
 * recipient controls the address the engine recorded, so the identity is created active and verified.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class CompleteGameAccountReconstruction
{
    public function __construct(
        private GameAccountConfiguration $configuration,
        private GameAccountReconstructionConfiguration $reconConfig,
        private ResolveActiveGameDriver $driverResolver,
        private CreateGameAccountReconstructionToken $tokens,
        private GameAccountOperationsLogger $logger,
        private CorrelationContext $correlationContext,
        private Hasher $hasher,
        private DatabaseManager $database,
        private ReconstructionEligibility $eligibility,
    ) {}

    /**
     * Resolve a usable link without changing anything.
     *
     * The GET page uses this so opening a link neither consumes the token nor mutates either identity.
     *
     * @throws GameAccountReconstructionLinkExpiredException
     * @throws GameAccountReconstructionLinkInvalidException
     */
    public function requireUsableRecord(string $rawToken): GameAccountReconstruction
    {
        return $this->resolveToken($rawToken)->reconstruction()->sole();
    }

    /**
     * Create the LAAC identity, overwrite the engine password, and consume the link.
     *
     * @throws GameAccountOperationException
     * @throws GameAccountReconstructionLinkExpiredException
     * @throws GameAccountReconstructionLinkInvalidException
     * @throws Throwable
     */
    public function complete(
        string $rawToken,
        #[SensitiveParameter] string $plainPassword,
    ): User {
        [$record, $token, $operation] = $this->claimCompletion($rawToken);

        try {
            $driver = $this->requirePasswordWriter($record);
        } catch (Throwable $exception) {
            $this->releaseClaimAfterFailure($record, $operation, $exception);

            throw $exception;
        }

        $this->safelyLog(fn () => $this->logger->started(
            $operation->operation_uuid,
            null,
            $record->server_key,
            $record->driver_key,
            $record->driver_profile,
            GameAccountOperationType::Reconstruct,
        ));

        try {
            // The engine write is an idempotent overwrite, so a resumed attempt repeats it rather than
            // skipping it: skipping would store one password in LAAC while the engine kept another.
            $driver->updateGameAccountPassword(new GameAccountPasswordChangeRequest(
                $record->external_account_id,
                $plainPassword,
                $operation->idempotency_key,
            ));
            $operation->forceFill(['status' => GameAccountOperationStatus::GameCommitted])->save();
        } catch (Throwable $exception) {
            $this->releaseClaimAfterFailure($record, $operation, $exception);

            throw $exception;
        }

        try {
            $user = $this->createIdentity($record, $token, $operation, $plainPassword);
        } catch (Throwable $exception) {
            $this->parkAfterPartialCommit($record, $token, $operation, $exception);

            throw $exception;
        }

        $durationMs = (int) ($operation->refresh()->duration_ms ?? 0);
        $this->safelyLog(fn () => $this->logger->completed(
            $operation->operation_uuid,
            (int) $user->getKey(),
            GameAccountOperationType::Reconstruct,
            $durationMs,
        ));

        return $user;
    }

    /**
     * Resolve the token by digest, distinguishing an expired link from an unusable one.
     *
     * @throws GameAccountReconstructionLinkExpiredException
     * @throws GameAccountReconstructionLinkInvalidException
     */
    private function resolveToken(string $rawToken): GameAccountReconstructionToken
    {
        $token = GameAccountReconstructionToken::query()
            ->where('token_hash', $this->tokens->hashToken($rawToken))
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->first();

        if (! $token instanceof GameAccountReconstructionToken) {
            throw new GameAccountReconstructionLinkInvalidException;
        }

        if ($token->expires_at->isPast()) {
            throw new GameAccountReconstructionLinkExpiredException;
        }

        $record = $token->reconstruction;

        if (! $record instanceof GameAccountReconstruction
            || $record->status !== GameAccountReconstructionStatus::LinkSent
            || $record->revoked_at !== null
        ) {
            throw new GameAccountReconstructionLinkInvalidException;
        }

        return $token;
    }

    /**
     * Atomically validate and claim one token before any game-database write.
     *
     * @return array{GameAccountReconstruction, GameAccountReconstructionToken, GameAccountOperation}
     *
     * @throws Throwable
     */
    private function claimCompletion(string $rawToken): array
    {
        $claimed = $this->database->connection('app')->transaction(function () use ($rawToken): ?array {
            $token = GameAccountReconstructionToken::query()
                ->where('token_hash', $this->tokens->hashToken($rawToken))
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->lockForUpdate()
                ->first();

            if (! $token instanceof GameAccountReconstructionToken) {
                throw new GameAccountReconstructionLinkInvalidException;
            }

            if ($token->expires_at->isPast()) {
                throw new GameAccountReconstructionLinkExpiredException;
            }

            $record = GameAccountReconstruction::query()->lockForUpdate()->find($token->reconstruction_id);

            if (! $record instanceof GameAccountReconstruction
                || ! in_array($record->status, [
                    GameAccountReconstructionStatus::LinkSent,
                    GameAccountReconstructionStatus::Completing,
                ], true)
                || $record->revoked_at !== null
            ) {
                throw new GameAccountReconstructionLinkInvalidException;
            }

            $decision = $this->eligibility->evaluate($record);

            if ($decision->status !== GameAccountReconstructionStatus::Ready) {
                $this->tokens->revokeActiveTokens($record);
                $record->forceFill([
                    'status' => $decision->status,
                    'conflict_reason' => $decision->conflict,
                ])->save();

                return null;
            }

            $operation = $this->prepareOperation($record, $token);
            $record->forceFill(['status' => GameAccountReconstructionStatus::Completing])->save();

            return [$record, $token, $operation];
        });

        if ($claimed === null) {
            throw new GameAccountReconstructionLinkInvalidException(
                'This game account can no longer be reconstructed automatically. Contact support.',
            );
        }

        return $claimed;
    }

    /**
     * Commit the journal row before the engine write so a crash leaves a trusted resume point.
     *
     * The idempotency key cannot include a LAAC user id, because none exists yet. It is derived from the
     * record and token identifiers: stable across a retry of the same link, distinct for a re-sent link,
     * and free of secret material. The submitted password is deliberately excluded, because the player
     * may legitimately retry with a different one.
     *
     * @throws GameAccountOperationException
     * @throws Throwable
     */
    private function prepareOperation(
        GameAccountReconstruction $record,
        GameAccountReconstructionToken $token,
    ): GameAccountOperation {
        $operationUuid = (string) Str::uuid();
        $idempotencyKey = hash('sha256', implode('|', [
            GameAccountOperationType::Reconstruct->value,
            $record->server_key,
            $record->driver_key,
            $record->driver_profile,
            (string) $record->getKey(),
            (string) $token->getKey(),
        ]));
        $existing = GameAccountOperation::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing instanceof GameAccountOperation) {
            if ($existing->status === GameAccountOperationStatus::Completed) {
                throw new GameAccountOperationException(
                    GameAccountFailureCategory::ExternalAccountAlreadyLinked,
                    'This game account has already been reconstructed.',
                );
            }

            if (in_array($existing->status, [
                GameAccountOperationStatus::Prepared,
                GameAccountOperationStatus::GameCommitted,
            ], true) && $existing->started_at->gt(
                now()->subSeconds($this->reconConfig->completionPreparedTimeoutSeconds()),
            )) {
                throw new GameAccountOperationException(
                    GameAccountFailureCategory::OperationInProgress,
                    'Another request is already completing this reconstruction.',
                );
            }

            $existing->forceFill([
                'status' => GameAccountOperationStatus::Prepared,
                'failure_category' => null,
                'attempt_count' => $existing->attempt_count + 1,
                'correlation_id' => $this->correlationContext->correlationId(),
                'started_at' => now(),
                'completed_at' => null,
                'duration_ms' => null,
            ])->save();

            return $existing;
        }

        return GameAccountOperation::query()->create([
            'operation_uuid' => $operationUuid,
            'idempotency_key' => $idempotencyKey,
            'user_id' => null,
            'game_account_link_id' => null,
            'server_key' => $record->server_key,
            'driver_key' => $record->driver_key,
            'driver_profile' => $record->driver_profile,
            'operation_type' => GameAccountOperationType::Reconstruct,
            'status' => GameAccountOperationStatus::Prepared,
            'external_account_id' => $record->external_account_id,
            'correlation_id' => $this->correlationContext->correlationId(),
            'started_at' => now(),
        ]);
    }

    /**
     * Create the identity, the neutral link, and the completed journal state in one local transaction.
     *
     * @throws Throwable
     */
    private function createIdentity(
        GameAccountReconstruction $record,
        GameAccountReconstructionToken $token,
        GameAccountOperation $operation,
        #[SensitiveParameter] string $plainPassword,
    ): User {
        $completedAt = now();
        $durationMs = max(0, (int) $operation->started_at->diffInMilliseconds($completedAt));

        /** @var User $user */
        $user = $this->database->connection('app')->transaction(function () use (
            $record,
            $token,
            $operation,
            $plainPassword,
            $completedAt,
            $durationMs,
        ): User {
            $locked = GameAccountReconstruction::query()->lockForUpdate()->findOrFail($record->getKey());

            if ($locked->status !== GameAccountReconstructionStatus::Completing) {
                throw new GameAccountReconstructionLinkInvalidException;
            }

            $user = User::query()->create([
                'nickname' => $record->account_name,
                // The normalized address is stored so the unique index and duplicate detection agree.
                'email' => (string) $record->email_normalized,
                'password' => $this->hasher->make($plainPassword),
                'status' => PublicUserStatus::Active,
            ]);
            // Verification state is guarded against mass assignment, so it is set explicitly. Using the
            // link proves control of the address the engine recorded, which is the same standard the
            // ordinary verification link applies.
            $user->forceFill(['email_verified_at' => $completedAt])->save();
            $link = UserGameAccountLink::query()->create([
                'user_id' => $user->getKey(),
                'server_key' => $record->server_key,
                'driver_key' => $record->driver_key,
                'driver_profile' => $record->driver_profile,
                'external_account_id' => $record->external_account_id,
                'status' => GameAccountLinkStatus::Active,
                'last_reconciled_at' => $completedAt,
            ]);
            $token->forceFill(['used_at' => $completedAt])->save();
            $this->tokens->revokeActiveTokens($locked);
            $locked->forceFill([
                'status' => GameAccountReconstructionStatus::Completed,
                'conflict_reason' => null,
                'completed_at' => $completedAt,
                'user_id' => $user->getKey(),
                'game_account_link_id' => $link->getKey(),
            ])->save();
            $operation->forceFill([
                'user_id' => $user->getKey(),
                'game_account_link_id' => $link->getKey(),
                'status' => GameAccountOperationStatus::Completed,
                'completed_at' => $completedAt,
                'duration_ms' => $durationMs,
            ])->save();

            return $user;
        });

        return $user;
    }

    /**
     * Record the one failure mode an operator has to resolve by hand.
     *
     * The engine password has already been changed but no LAAC identity exists, so the link is revoked
     * and the record parked. This is logged at error level because nothing else can detect it.
     */
    private function parkAfterPartialCommit(
        GameAccountReconstruction $record,
        GameAccountReconstructionToken $token,
        GameAccountOperation $operation,
        Throwable $exception,
    ): void {
        $this->recordFailure($operation, $exception, GameAccountFailureCategory::PartialCommit);
        $this->tokens->revokeActiveTokens($record);
        $token->forceFill(['revoked_at' => now()])->save();
        $record->forceFill([
            'status' => GameAccountReconstructionStatus::Conflict,
            'conflict_reason' => GameAccountReconstructionConflict::AlreadyLinked,
        ])->save();
        $this->safelyLog(fn () => $this->logger->reconstructionPartialCommit(
            $operation->operation_uuid,
            (int) $record->getKey(),
            $record->server_key,
            $exception::class,
        ));
    }

    private function recordFailure(
        GameAccountOperation $operation,
        Throwable $exception,
        ?GameAccountFailureCategory $forcedCategory = null,
    ): void {
        $category = $forcedCategory
            ?? ($exception instanceof GameAccountOperationException
                ? $exception->failureCategory
                : GameAccountFailureCategory::Unexpected);
        $completedAt = now();
        $durationMs = max(0, (int) $operation->started_at->diffInMilliseconds($completedAt));
        $operation->forceFill([
            'status' => GameAccountOperationStatus::Failed,
            'failure_category' => $category,
            'completed_at' => $completedAt,
            'duration_ms' => $durationMs,
        ])->save();
        $this->safelyLog(fn () => $this->logger->failed(
            $operation->operation_uuid,
            null,
            GameAccountOperationType::Reconstruct,
            $category,
            $durationMs,
            $exception::class,
        ));
    }

    private function releaseClaimAfterFailure(
        GameAccountReconstruction $record,
        GameAccountOperation $operation,
        Throwable $exception,
    ): void {
        $this->recordFailure($operation, $exception);
        GameAccountReconstruction::query()
            ->whereKey($record->getKey())
            ->where('status', GameAccountReconstructionStatus::Completing->value)
            ->update(['status' => GameAccountReconstructionStatus::LinkSent->value]);
        $record->forceFill(['status' => GameAccountReconstructionStatus::LinkSent]);
    }

    private function safelyLog(callable $write): void
    {
        try {
            $write();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Require a driver that matches the record and can overwrite an engine password.
     *
     * @throws GameAccountOperationException
     */
    private function requirePasswordWriter(GameAccountReconstruction $record): GameAccountPasswordUpdaterInterface
    {
        if (! $this->configuration->enabled()) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::DriverDisabled,
                'Game-account integration is disabled.',
            );
        }

        try {
            $driver = $this->driverResolver->resolve();
        } catch (GameDriverOperationException $exception) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'Game-account integration is not available.',
                $exception,
            );
        }

        $this->ensureDriverMatchesRecord($driver, $record);

        if ($driver instanceof GameAccountPasswordUpdaterInterface
            && $driver->descriptor()->supports(GameDriverCapability::AccountPasswordChange)
        ) {
            return $driver;
        }

        throw new GameAccountOperationException(
            GameAccountFailureCategory::CapabilityNotSupported,
            'The configured game driver cannot overwrite an engine password.',
        );
    }

    /** @throws GameAccountOperationException */
    private function ensureDriverMatchesRecord(
        GameDriverInterface $driver,
        GameAccountReconstruction $record,
    ): void {
        $descriptor = $driver->descriptor();

        if ($descriptor->key !== $record->driver_key || $descriptor->profile !== $record->driver_profile) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::LinkedAccountUnavailable,
                'The pending game account belongs to a different driver or schema profile.',
            );
        }
    }
}
