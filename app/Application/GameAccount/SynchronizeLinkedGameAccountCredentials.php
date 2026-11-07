<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\GameAccount\Contracts\GameAccountEmailUpdaterInterface;
use App\Domain\GameAccount\Contracts\GameAccountPasswordUpdaterInterface;
use App\Domain\GameAccount\GameAccountEmailChangeRequest;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountOperationType;
use App\Domain\GameAccount\GameAccountPasswordChangeRequest;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use App\Support\Correlation\CorrelationContext;
use Closure;
use Illuminate\Support\Str;
use Throwable;

/**
 * Apply credential changes to an already linked engine account without retaining plaintext password material.
 *
 * The caller owns the app-database transaction and must call complete() only after its local identity mutation has
 * succeeded. Each driver owns the transaction on its game-database connection.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class SynchronizeLinkedGameAccountCredentials
{
    public function __construct(
        private GameAccountConfiguration $configuration,
        private ResolveActiveGameDriver $driverResolver,
        private GameAccountOperationsLogger $logger,
        private CorrelationContext $correlationContext,
    ) {}

    /**
     * @throws Throwable
     */
    public function updateEmail(User $user, string $email): ?GameAccountOperation
    {
        return $this->execute(
            $user,
            GameAccountOperationType::ChangeEmail,
            GameDriverCapability::AccountEmailChange,
            GameAccountEmailUpdaterInterface::class,
            static function (
                GameDriverInterface $driver,
                string $externalAccountId,
                string $idempotencyKey,
            ) use ($email): void {
                assert($driver instanceof GameAccountEmailUpdaterInterface);
                $driver->updateGameAccountEmail(new GameAccountEmailChangeRequest(
                    $externalAccountId,
                    $email,
                    $idempotencyKey,
                ));
            },
        );
    }

    /**
     * @throws Throwable
     */
    public function updatePassword(User $user, string $plainPassword): ?GameAccountOperation
    {
        return $this->execute(
            $user,
            GameAccountOperationType::ChangePassword,
            GameDriverCapability::AccountPasswordChange,
            GameAccountPasswordUpdaterInterface::class,
            static function (
                GameDriverInterface $driver,
                string $externalAccountId,
                string $idempotencyKey,
            ) use ($plainPassword): void {
                assert($driver instanceof GameAccountPasswordUpdaterInterface);
                $driver->updateGameAccountPassword(new GameAccountPasswordChangeRequest(
                    $externalAccountId,
                    $plainPassword,
                    $idempotencyKey,
                ));
            },
        );
    }

    /**
     * Fail before issuing a confirmation token when an enabled integration cannot update this password.
     */
    public function ensurePasswordCanBeUpdated(User $user): void
    {
        if (! $this->configuration->enabled()) {
            return;
        }

        $link = $this->requireLink($user);
        if (! $link->credentials_managed) {
            return;
        }
        $this->resolveCompatibleDriver(
            $link,
            GameDriverCapability::AccountPasswordChange,
            GameAccountPasswordUpdaterInterface::class,
        );
    }

    /** Mark a game-committed operation complete only after the corresponding LAAC mutation succeeds. */
    public function complete(?GameAccountOperation $operation): void
    {
        if (! $operation instanceof GameAccountOperation) {
            return;
        }

        $completedAt = now();
        $durationMs = max(0, (int) $operation->started_at->diffInMilliseconds($completedAt));
        $operation->forceFill([
            'status' => GameAccountOperationStatus::Completed,
            'completed_at' => $completedAt,
            'duration_ms' => $durationMs,
        ])->save();
        $this->logger->completed(
            $operation->operation_uuid,
            (int) $operation->user_id,
            $operation->operation_type,
            $durationMs,
        );
    }

    /**
     * @param  class-string  $requiredInterface
     * @param  Closure(GameDriverInterface, string, string): void  $mutation
     */
    /**
     * @SuppressWarnings("PHPMD.CyclomaticComplexity")
     * @SuppressWarnings("PHPMD.NPathComplexity")
     */
    private function execute(
        User $user,
        GameAccountOperationType $type,
        GameDriverCapability $capability,
        string $requiredInterface,
        Closure $mutation,
    ): ?GameAccountOperation {
        if (! $this->configuration->enabled()) {
            return null;
        }

        $link = $this->requireLockedLink($user);
        if (! $link->credentials_managed) {
            return null;
        }
        $driver = $this->resolveCompatibleDriver($link, $capability, $requiredInterface);
        $descriptor = $driver->descriptor();

        $operation = $this->createOperation($user, $link, $type);
        $this->logger->started(
            $operation->operation_uuid,
            (int) $user->getKey(),
            $this->serverKey(),
            $descriptor->key,
            $descriptor->profile,
            $type,
        );

        try {
            $mutation($driver, $link->external_account_id, $operation->idempotency_key);
            $operation->forceFill(['status' => GameAccountOperationStatus::GameCommitted])->save();

            return $operation;
        } catch (Throwable $exception) {
            $category = $exception instanceof GameAccountOperationException
                ? $exception->failureCategory
                : GameAccountFailureCategory::Unexpected;
            $durationMs = max(0, (int) $operation->started_at->diffInMilliseconds(now()));
            $operation->forceFill([
                'status' => GameAccountOperationStatus::Failed,
                'failure_category' => $category,
                'completed_at' => now(),
                'duration_ms' => $durationMs,
            ])->save();
            $this->logger->failed(
                $operation->operation_uuid,
                (int) $user->getKey(),
                $type,
                $category,
                $durationMs,
                $exception::class,
            );

            throw $exception instanceof GameAccountOperationException
                ? $exception
                : new GameAccountOperationException(
                    GameAccountFailureCategory::Unexpected,
                    'The linked game-account credential could not be changed.',
                    $exception,
                );
        }
    }

    private function resolveDriver(): GameDriverInterface
    {
        try {
            return $this->driverResolver->resolve();
        } catch (GameDriverOperationException $exception) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'Game-account integration is not available.',
                $exception,
            );
        }
    }

    private function requireLink(User $user): UserGameAccountLink
    {
        $link = UserGameAccountLink::query()
            ->where('user_id', $user->getKey())
            ->where('server_key', $this->serverKey())
            ->first();

        return $this->ensureLinkIsAvailable($link);
    }

    private function requireLockedLink(User $user): UserGameAccountLink
    {
        $link = UserGameAccountLink::query()
            ->where('user_id', $user->getKey())
            ->where('server_key', $this->serverKey())
            ->lockForUpdate()
            ->first();

        return $this->ensureLinkIsAvailable($link);
    }

    private function ensureLinkIsAvailable(?UserGameAccountLink $link): UserGameAccountLink
    {

        if (! $link instanceof UserGameAccountLink) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::AccountLinkMissing,
                'Password changes are unavailable because this account is not linked to the configured game server.',
            );
        }

        if ($link->credentials_managed
            && ($link->status !== GameAccountLinkStatus::Active || $link->external_account_id === null)) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::LinkedAccountUnavailable,
                'The linked game account requires reconciliation before its credentials can be changed.',
            );
        }

        return $link;
    }

    /** @param class-string $requiredInterface */
    private function resolveCompatibleDriver(
        UserGameAccountLink $link,
        GameDriverCapability $capability,
        string $requiredInterface,
    ): GameDriverInterface {
        $driver = $this->resolveDriver();
        $descriptor = $driver->descriptor();

        if ($descriptor->key !== $link->driver_key || $descriptor->profile !== $link->driver_profile) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::LinkedAccountUnavailable,
                'The linked game account belongs to a different driver or schema profile.',
            );
        }

        if (! $descriptor->supports($capability) || ! is_a($driver, $requiredInterface)) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::CapabilityNotSupported,
                'The configured game driver cannot apply this account credential change.',
            );
        }

        return $driver;
    }

    private function createOperation(
        User $user,
        UserGameAccountLink $link,
        GameAccountOperationType $type,
    ): GameAccountOperation {
        $operationUuid = (string) Str::uuid();

        return GameAccountOperation::query()->create([
            'operation_uuid' => $operationUuid,
            'idempotency_key' => hash('sha256', implode('|', [
                $type->value,
                $this->serverKey(),
                (string) $user->getKey(),
                $operationUuid,
            ])),
            'user_id' => $user->getKey(),
            'game_account_link_id' => $link->getKey(),
            'server_key' => $this->serverKey(),
            'driver_key' => $link->driver_key,
            'driver_profile' => $link->driver_profile,
            'operation_type' => $type,
            'status' => GameAccountOperationStatus::Prepared,
            'external_account_id' => $link->external_account_id,
            'correlation_id' => $this->correlationContext->correlationId(),
            'started_at' => now(),
        ]);
    }

    private function serverKey(): string
    {
        return (string) config('game-driver.server_key');
    }
}
