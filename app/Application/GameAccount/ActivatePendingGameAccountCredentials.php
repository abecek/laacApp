<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\Contracts\GameAccountPasswordUpdaterInterface;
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
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Replace a provisional engine credential only after LAAC has verified the mailbox and current password.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ActivatePendingGameAccountCredentials
{
    public function __construct(
        private GameAccountConfiguration $configuration,
        private ResolveActiveGameDriver $driverResolver,
        private GameAccountOperationsLogger $logger,
        private CorrelationContext $correlationContext,
        private DatabaseManager $database,
        private Hasher $hasher,
    ) {}

    /** Determine whether this identity still owns a login-blocked game-account reservation. */
    public function isPending(User $user): bool
    {
        return UserGameAccountLink::query()
            ->where('user_id', $user->getKey())
            ->where('server_key', $this->serverKey())
            ->where('credentials_managed', true)
            ->where('status', GameAccountLinkStatus::PendingEmailVerification)
            ->exists();
    }

    /** Reject an incorrect current password before callers consume one-time verification state. */
    public function ensureCurrentPassword(User $user, string $plainPassword): void
    {
        if (! $this->hasher->check($plainPassword, $user->getAuthPassword())) {
            throw ValidationException::withMessages([
                'password' => __('The provided password is incorrect.'),
            ]);
        }
    }

    /**
     * Activate a pending credential without retaining the submitted password in local state or logs.
     *
     * @throws GameAccountOperationException
     * @throws ValidationException
     * @throws Throwable
     */
    public function activate(User $user, string $plainPassword): bool
    {
        $this->ensureVerifiedUser($user);

        $this->ensureCurrentPassword($user, $plainPassword);

        $link = $this->pendingLink($user);

        if (! $link instanceof UserGameAccountLink) {
            return false;
        }

        $driver = $this->resolveCompatibleDriver($link);
        $operation = $this->createOperation($user, $link);
        $this->logger->started(
            $operation->operation_uuid,
            (int) $user->getKey(),
            $link->server_key,
            $link->driver_key,
            $link->driver_profile,
            GameAccountOperationType::ActivateCredentials,
        );

        try {
            assert($driver instanceof GameAccountPasswordUpdaterInterface);
            $driver->updateGameAccountPassword(new GameAccountPasswordChangeRequest(
                (string) $link->external_account_id,
                $plainPassword,
                $operation->idempotency_key,
            ));
            $operation->forceFill(['status' => GameAccountOperationStatus::GameCommitted])->save();
        } catch (Throwable $exception) {
            $this->recordFailure($operation, $exception);

            throw $exception instanceof GameAccountOperationException
                ? $exception
                : new GameAccountOperationException(
                    GameAccountFailureCategory::Unexpected,
                    'The pending game-account credential could not be activated.',
                    $exception,
                );
        }

        $this->complete($link, $operation);

        return true;
    }

    private function ensureVerifiedUser(User $user): void
    {
        if ($user->getRawOriginal('status') !== PublicUserStatus::Active->value
            || $user->getRawOriginal('email_verified_at') === null
        ) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::LinkedAccountUnavailable,
                'The LAAC identity must be email-verified before game credentials can be activated.',
            );
        }
    }

    private function pendingLink(User $user): ?UserGameAccountLink
    {
        /** @var UserGameAccountLink|null $link */
        $link = UserGameAccountLink::query()
            ->where('user_id', $user->getKey())
            ->where('server_key', $this->serverKey())
            ->where('credentials_managed', true)
            ->where('status', GameAccountLinkStatus::PendingEmailVerification)
            ->first();

        return $link;
    }

    private function resolveCompatibleDriver(UserGameAccountLink $link): GameDriverInterface
    {
        if (! $this->configuration->enabled()) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'Game-account integration must be enabled to activate pending credentials.',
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

        $descriptor = $driver->descriptor();

        if ($descriptor->key !== $link->driver_key || $descriptor->profile !== $link->driver_profile) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::LinkedAccountUnavailable,
                'The pending game account belongs to a different driver or schema profile.',
            );
        }

        if (! $descriptor->supports(GameDriverCapability::AccountPasswordChange)
            || ! $driver instanceof GameAccountPasswordUpdaterInterface
        ) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::CapabilityNotSupported,
                'The configured game driver cannot activate pending account credentials.',
            );
        }

        return $driver;
    }

    private function createOperation(User $user, UserGameAccountLink $link): GameAccountOperation
    {
        $operationUuid = (string) Str::uuid();

        return GameAccountOperation::query()->create([
            'operation_uuid' => $operationUuid,
            'idempotency_key' => hash('sha256', implode('|', [
                GameAccountOperationType::ActivateCredentials->value,
                $link->server_key,
                (string) $user->getKey(),
                $operationUuid,
            ])),
            'user_id' => $user->getKey(),
            'game_account_link_id' => $link->getKey(),
            'server_key' => $link->server_key,
            'driver_key' => $link->driver_key,
            'driver_profile' => $link->driver_profile,
            'operation_type' => GameAccountOperationType::ActivateCredentials,
            'status' => GameAccountOperationStatus::Prepared,
            'external_account_id' => $link->external_account_id,
            'correlation_id' => $this->correlationContext->correlationId(),
            'started_at' => now(),
        ]);
    }

    /** Mark the link active only after the game database accepted the real credential. */
    private function complete(UserGameAccountLink $link, GameAccountOperation $operation): void
    {
        $completedAt = now();
        $durationMs = max(0, (int) $operation->started_at->diffInMilliseconds($completedAt));

        $this->database->connection('app')->transaction(function () use (
            $link,
            $operation,
            $completedAt,
            $durationMs,
        ): void {
            $link->forceFill([
                'status' => GameAccountLinkStatus::Active,
                'last_reconciled_at' => $completedAt,
            ])->save();
            $operation->forceFill([
                'status' => GameAccountOperationStatus::Completed,
                'completed_at' => $completedAt,
                'duration_ms' => $durationMs,
            ])->save();
        });

        $this->logger->completed(
            $operation->operation_uuid,
            (int) $operation->user_id,
            GameAccountOperationType::ActivateCredentials,
            $durationMs,
        );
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
            (int) $operation->user_id,
            GameAccountOperationType::ActivateCredentials,
            $category,
            $durationMs,
            $exception::class,
        );
    }

    private function serverKey(): string
    {
        return (string) config('game-driver.server_key');
    }
}
