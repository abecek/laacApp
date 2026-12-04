<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Data\PendingGameAccountRegistration;
use App\Application\GameAccount\Exceptions\AccountMakerSetupException;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\GameAccount\Contracts\GameAccountProvisionerInterface;
use App\Domain\GameAccount\Contracts\PendingGameLoginBlockInterface;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountOperationType;
use App\Domain\GameAccount\GameAccountProvisioningCredentialState;
use App\Domain\GameAccount\GameAccountProvisioningRequest;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use App\Support\Correlation\CorrelationContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Persist a resumable LAAC journal around synchronous engine provisioning.
 *
 * The journal is committed before the game write. Only a journal row that LAAC previously moved to `game_committed`
 * may resume without another insert. This prevents an unrelated pre-existing engine account from being claimed as an
 * "idempotent" registration merely because the registrant knows its email and password.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ProvisionGameAccountForUser
{
    public function __construct(
        private GameAccountConfiguration $configuration,
        private ResolveActiveGameDriver $driverResolver,
        private GameAccountOperationsLogger $logger,
        private CorrelationContext $correlationContext,
    ) {}

    /**
     * Provision before the LAAC user transaction so failure cannot leave a usable portal identity.
     *
     * @SuppressWarnings("PHPMD.CyclomaticComplexity")
     * @SuppressWarnings("PHPMD.NPathComplexity")
     * @SuppressWarnings("PHPMD.ExcessiveMethodLength")
     */
    public function provision(
        string $nickname,
        string $email,
        string $plainPassword,
    ): ?PendingGameAccountRegistration {
        if (! $this->configuration->enabled()) {
            return null;
        }

        $driver = $this->resolveDriver();
        $descriptor = $driver->descriptor();

        if ($descriptor->key === 'null') {
            throw new AccountMakerSetupException(
                GameAccountFailureCategory::DriverDisabled,
                'Registration requires a game account because GAME_ACCOUNT_INTEGRATION_ENABLED=true, '
                .'but GAME_DRIVER is null. Select a driver (GAME_DRIVER=tfs for TFS), set GAME_DRIVER_PROFILE '
                .'to the matching schema and configure game_runtime with SQL write access. Registration uses '
                .'the runtime connection directly and does not require Game Bridge. For portal-only registration, '
                .'set GAME_ACCOUNT_INTEGRATION_ENABLED=false. Character creation is enabled separately after '
                .'configuring the starting town, spawn and equipment for your map. '
                .'See docs/game-account-integration.md and docs/character-creation.md.',
            );
        }

        if (! $descriptor->supports(GameDriverCapability::AccountCreate)
            || ! $driver instanceof GameAccountProvisionerInterface
        ) {
            throw new AccountMakerSetupException(
                GameAccountFailureCategory::CapabilityNotSupported,
                'The selected driver cannot create game accounts. Select a GAME_DRIVER and GAME_DRIVER_PROFILE '
                .'with accounts.create support, or disable GAME_ACCOUNT_INTEGRATION_ENABLED for portal-only registration.',
            );
        }

        $credentialState = $this->configuration->blockUnverifiedLogin()
            ? GameAccountProvisioningCredentialState::PendingEmailVerification
            : GameAccountProvisioningCredentialState::Active;

        if ($credentialState === GameAccountProvisioningCredentialState::PendingEmailVerification
            && (! $descriptor->supports(GameDriverCapability::AccountPendingEmailVerificationLoginBlock)
                || ! $driver instanceof PendingGameLoginBlockInterface)
        ) {
            throw new AccountMakerSetupException(
                GameAccountFailureCategory::CapabilityNotSupported,
                'The selected driver cannot block game login before email verification. Choose a compatible '
                .'GAME_DRIVER_PROFILE or review GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN.',
            );
        }

        $idempotencyKey = $this->registrationIdempotencyKey(
            $descriptor->key,
            $descriptor->profile,
            $nickname,
            $email,
            $plainPassword,
            $credentialState,
        );
        $operation = GameAccountOperation::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($operation instanceof GameAccountOperation
            && $operation->status === GameAccountOperationStatus::GameCommitted
            && $operation->external_account_id !== null
        ) {
            return $this->pendingRegistration($operation);
        }

        if ($operation instanceof GameAccountOperation
            && $operation->status === GameAccountOperationStatus::Completed
        ) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ExternalAccountAlreadyLinked,
                'The game account is already linked to a LAAC identity.',
            );
        }

        if ($operation instanceof GameAccountOperation
            && $operation->status === GameAccountOperationStatus::Prepared
            && $operation->started_at->greaterThan(
                now()->subSeconds($this->configuration->provisioningPreparedTimeoutSeconds()),
            )
        ) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::OperationInProgress,
                'An identical game-account registration is already in progress.',
            );
        }

        $operation = $this->prepareOperation($operation, $idempotencyKey, $descriptor->key, $descriptor->profile);
        $this->logger->started(
            $operation->operation_uuid,
            null,
            $this->serverKey(),
            $descriptor->key,
            $descriptor->profile,
            GameAccountOperationType::Provision,
        );

        try {
            $result = $driver->provision(new GameAccountProvisioningRequest(
                $nickname,
                $email,
                $plainPassword,
                $idempotencyKey,
                $credentialState,
            ));
            $operation->forceFill([
                'status' => GameAccountOperationStatus::GameCommitted,
                'external_account_id' => $result->externalAccountId,
            ])->save();

            return $this->pendingRegistration($operation);
        } catch (Throwable $exception) {
            $this->recordFailure($operation, $exception);

            throw $exception instanceof GameAccountOperationException
                ? $exception
                : new GameAccountOperationException(
                    GameAccountFailureCategory::Unexpected,
                    'The game account could not be provisioned.',
                    $exception,
                );
        }
    }

    /** Attach game-committed state inside the same app transaction that creates the canonical LAAC user. */
    public function complete(?PendingGameAccountRegistration $registration, User $user): ?UserGameAccountLink
    {
        if (! $registration instanceof PendingGameAccountRegistration) {
            return null;
        }

        $link = UserGameAccountLink::query()->create([
            'user_id' => $user->getKey(),
            'server_key' => $registration->serverKey,
            'driver_key' => $registration->driverKey,
            'driver_profile' => $registration->driverProfile,
            'external_account_id' => $registration->externalAccountId,
            'status' => $registration->credentialState === GameAccountProvisioningCredentialState::PendingEmailVerification
                ? GameAccountLinkStatus::PendingEmailVerification
                : GameAccountLinkStatus::Active,
            'last_reconciled_at' => now(),
        ]);
        $completedAt = now();
        $durationMs = max(0, (int) $registration->operation->started_at->diffInMilliseconds($completedAt));
        $registration->operation->forceFill([
            'user_id' => $user->getKey(),
            'game_account_link_id' => $link->getKey(),
            'status' => GameAccountOperationStatus::Completed,
            'completed_at' => $completedAt,
            'duration_ms' => $durationMs,
        ])->save();
        $this->logger->completed(
            $registration->operation->operation_uuid,
            (int) $user->getKey(),
            GameAccountOperationType::Provision,
            $durationMs,
        );

        return $link;
    }

    private function resolveDriver(): GameDriverInterface
    {
        try {
            return $this->driverResolver->resolve();
        } catch (GameDriverOperationException $exception) {
            throw new AccountMakerSetupException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'LAAC could not initialize the game driver for registration. Check GAME_DRIVER, GAME_DRIVER_PROFILE '
                .'and the installed driver package. Run php artisan game:driver:schema-check after selecting the profile.',
                $exception,
            );
        }
    }

    private function prepareOperation(
        ?GameAccountOperation $operation,
        string $idempotencyKey,
        string $driverKey,
        string $driverProfile,
    ): GameAccountOperation {
        if ($operation instanceof GameAccountOperation) {
            $operation->forceFill([
                'status' => GameAccountOperationStatus::Prepared,
                'failure_category' => null,
                'attempt_count' => ((int) $operation->attempt_count) + 1,
                'correlation_id' => $this->correlationContext->correlationId(),
                'started_at' => now(),
                'completed_at' => null,
                'duration_ms' => null,
            ])->save();

            return $operation;
        }

        try {
            return GameAccountOperation::query()->create([
                'operation_uuid' => (string) Str::uuid(),
                'idempotency_key' => $idempotencyKey,
                'server_key' => $this->serverKey(),
                'driver_key' => $driverKey,
                'driver_profile' => $driverProfile,
                'operation_type' => GameAccountOperationType::Provision,
                'status' => GameAccountOperationStatus::Prepared,
                'correlation_id' => $this->correlationContext->correlationId(),
                'started_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::OperationInProgress,
                'An identical game-account registration is already in progress.',
                $exception,
            );
        }
    }

    private function recordFailure(GameAccountOperation $operation, Throwable $exception): void
    {
        $category = $exception instanceof GameAccountOperationException
            ? $exception->failureCategory
            : GameAccountFailureCategory::Unexpected;
        $completedAt = now();
        $durationMs = max(0, (int) $operation->started_at->diffInMilliseconds($completedAt));
        $operation->forceFill([
            'status' => GameAccountOperationStatus::Failed,
            'failure_category' => $category,
            'completed_at' => $completedAt,
            'duration_ms' => $durationMs,
        ])->save();
        $this->logger->failed(
            $operation->operation_uuid,
            null,
            GameAccountOperationType::Provision,
            $category,
            $durationMs,
            $exception::class,
        );
    }

    private function pendingRegistration(GameAccountOperation $operation): PendingGameAccountRegistration
    {
        return new PendingGameAccountRegistration(
            $operation,
            (string) $operation->external_account_id,
            $operation->server_key,
            $operation->driver_key,
            $operation->driver_profile,
            $this->configuration->blockUnverifiedLogin()
                ? GameAccountProvisioningCredentialState::PendingEmailVerification
                : GameAccountProvisioningCredentialState::Active,
        );
    }

    private function registrationIdempotencyKey(
        string $driverKey,
        string $driverProfile,
        string $nickname,
        string $email,
        string $plainPassword,
        GameAccountProvisioningCredentialState $credentialState,
    ): string {
        return hash_hmac('sha256', implode('|', [
            GameAccountOperationType::Provision->value,
            $this->serverKey(),
            $driverKey,
            $driverProfile,
            mb_strtolower($nickname),
            mb_strtolower($email),
            $credentialState->value,
            $plainPassword,
        ]), (string) config('app.key'));
    }

    private function serverKey(): string
    {
        return (string) config('game-driver.server_key');
    }
}
