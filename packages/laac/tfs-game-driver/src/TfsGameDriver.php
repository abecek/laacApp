<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\GameAccountConfiguration;
use App\Application\GameDriver\Contracts\GameDriverSchemaInspectorInterface;
use App\Application\GameDriver\Data\GameSchemaValidationResultData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameAccount\GameAccountEmailChangeRequest;
use App\Domain\GameAccount\GameAccountEmailUpdaterInterface;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountLookupInterface;
use App\Domain\GameAccount\GameAccountPasswordChangeRequest;
use App\Domain\GameAccount\GameAccountPasswordUpdaterInterface;
use App\Domain\GameAccount\GameAccountProvisionerInterface;
use App\Domain\GameAccount\GameAccountProvisioningCredentialState;
use App\Domain\GameAccount\GameAccountProvisioningRequest;
use App\Domain\GameAccount\GameAccountProvisioningResult;
use App\Domain\GameAccount\GameAccountRecordData;
use App\Domain\GameAccount\PendingGameLoginBlockInterface;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Official account writer for the explicitly supported TFS schema profiles.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class TfsGameDriver implements GameAccountEmailUpdaterInterface, GameAccountLookupInterface, GameAccountPasswordUpdaterInterface, GameAccountProvisionerInterface, GameDriverInterface, GameDriverSchemaInspectorInterface, PendingGameLoginBlockInterface
{
    public function __construct(
        private string $configuredProfile,
        private Container $container,
        private TfsWriteFailureClassifier $failureClassifier,
    ) {}

    public function descriptor(): GameDriverDescriptor
    {
        $profile = $this->descriptorProfile();

        return new GameDriverDescriptor(
            key: 'tfs',
            name: 'LAAC TFS game driver',
            packageName: 'laac/tfs-game-driver',
            version: '1.0.0',
            apiVersion: GameDriverApiVersion::CURRENT,
            profile: $profile->value,
            capabilities: [
                GameDriverCapability::AccountLookup,
                GameDriverCapability::AccountCreate,
                GameDriverCapability::AccountPendingEmailVerificationLoginBlock,
                GameDriverCapability::AccountEmailChange,
                GameDriverCapability::AccountPasswordChange,
            ],
        );
    }

    public function inspectGameSchema(): GameSchemaValidationResultData
    {
        try {
            $profile = $this->profile();
            $columns = $this->columnListing($this->readConnection());
            $missing = array_values(array_diff($profile->requiredColumns(), $columns));
            sort($columns);

            return new GameSchemaValidationResultData(
                compatible: $missing === [],
                profile: $profile->value,
                fingerprint: hash('sha256', implode('|', $columns)),
                issueCodes: $missing === [] ? [] : ['accounts.required_columns_missing'],
            );
        } catch (GameAccountOperationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::SourceUnavailable,
                'The TFS account schema could not be inspected.',
                $exception,
            );
        }
    }

    public function provision(GameAccountProvisioningRequest $request): GameAccountProvisioningResult
    {
        $this->validateIdentity($request->nickname, $request->email);
        $profile = $this->profile();
        $passwordHash = $request->credentialState === GameAccountProvisioningCredentialState::PendingEmailVerification
            ? $this->pendingEmailVerificationPassword($request->idempotencyKey)
            : $this->hashPassword($request->plainPassword);

        try {
            return $this->runtimeConnection()->transaction(function () use (
                $request,
                $profile,
                $passwordHash,
            ): GameAccountProvisioningResult {
                $existing = $this->runtimeConnection()
                    ->table('accounts')
                    ->where('name', $request->nickname)
                    ->lockForUpdate()
                    ->first();

                if (is_object($existing)) {
                    throw new GameAccountOperationException(
                        GameAccountFailureCategory::AccountNameTaken,
                        'The game account name is already in use.',
                    );
                }

                if ($this->emailIsUsedByAnotherAccount($request->email)) {
                    throw new GameAccountOperationException(
                        GameAccountFailureCategory::EmailConflict,
                        'The email address is already used by a game account.',
                    );
                }

                $values = [
                    'name' => $request->nickname,
                    'email' => $request->email,
                    'password' => $passwordHash,
                ];

                if ($profile->includesCreationTimestamp()) {
                    $values['creation'] = now()->timestamp;
                }

                $id = $this->runtimeConnection()->table('accounts')->insertGetId($values);

                return new GameAccountProvisioningResult((string) $id);
            });
        } catch (GameAccountOperationException $exception) {
            throw $exception;
        } catch (QueryException $exception) {
            throw new GameAccountOperationException(
                $this->failureClassifier->classify($exception),
                'The TFS account could not be created.',
                $exception,
            );
        } catch (Throwable $exception) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::SourceUnavailable,
                'The TFS account database is unavailable.',
                $exception,
            );
        }
    }

    public function updateGameAccountEmail(GameAccountEmailChangeRequest $request): void
    {
        $this->validateEmail($request->email);
        $this->updateAccount(
            $request->externalAccountId,
            ['email' => $request->email],
            $request->email,
        );
    }

    public function findGameAccountByExternalId(string $externalAccountId): ?GameAccountRecordData
    {
        return $this->findAccount('id', $externalAccountId);
    }

    public function findGameAccountByNickname(string $nickname): ?GameAccountRecordData
    {
        return $this->findAccount('name', $nickname);
    }

    public function updateGameAccountPassword(GameAccountPasswordChangeRequest $request): void
    {
        $this->updateAccount($request->externalAccountId, [
            'password' => $this->hashPassword($request->plainPassword),
        ]);
    }

    /** @param array<string, scalar> $values */
    private function updateAccount(
        string $externalAccountId,
        array $values,
        ?string $newEmail = null,
    ): void {
        try {
            $this->runtimeConnection()->transaction(function () use ($externalAccountId, $values, $newEmail): void {
                $account = $this->runtimeConnection()
                    ->table('accounts')
                    ->where('id', $externalAccountId)
                    ->lockForUpdate()
                    ->first();

                if (! is_object($account)) {
                    throw new GameAccountOperationException(
                        GameAccountFailureCategory::LinkedAccountUnavailable,
                        'The linked game account does not exist.',
                    );
                }

                if ($newEmail !== null && $this->emailIsUsedByAnotherAccount($newEmail, $externalAccountId)) {
                    throw new GameAccountOperationException(
                        GameAccountFailureCategory::EmailConflict,
                        'The email address is already used by another game account.',
                    );
                }

                // Updating an already-equal value is a successful idempotent replay, even when MySQL reports 0 rows.
                $this->runtimeConnection()->table('accounts')->where('id', $externalAccountId)->update($values);
            });
        } catch (GameAccountOperationException $exception) {
            throw $exception;
        } catch (QueryException $exception) {
            throw new GameAccountOperationException(
                $this->failureClassifier->classify($exception),
                'The linked game account could not be updated.',
                $exception,
            );
        } catch (Throwable $exception) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::SourceUnavailable,
                'The TFS account database is unavailable.',
                $exception,
            );
        }
    }

    /**
     * TFS schemas do not enforce unique account emails, so the driver must protect that identity boundary itself.
     */
    private function emailIsUsedByAnotherAccount(string $email, ?string $excludedAccountId = null): bool
    {
        $query = $this->runtimeConnection()
            ->table('accounts')
            ->whereRaw('LOWER(TRIM(email)) = ?', [strtolower(trim($email))]);

        if ($excludedAccountId !== null) {
            $query->where('id', '<>', $excludedAccountId);
        }

        return is_object($query->lockForUpdate()->first(['id']));
    }

    private function profile(): TfsAccountSchemaProfile
    {
        return TfsAccountSchemaProfile::configured($this->configuredProfile);
    }

    /** Validate package configuration during driver resolution, before any database operation starts. */
    private function descriptorProfile(): TfsAccountSchemaProfile
    {
        try {
            $profile = $this->profile();
        } catch (GameAccountOperationException $exception) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::ConfigurationInvalid,
                'The configured TFS account schema profile is not supported.',
                $exception,
            );
        }

        if (config('tfs-game-driver.password_hash') !== 'sha1') {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::ConfigurationInvalid,
                'The configured TFS password hashing strategy is not supported.',
            );
        }

        return $profile;
    }

    private function readConnection(): Connection
    {
        return $this->database()->connection('game');
    }

    private function runtimeConnection(): Connection
    {
        return $this->database()->connection($this->configuration()->runtimeConnectionName());
    }

    private function database(): DatabaseManager
    {
        return $this->container->make(DatabaseManager::class);
    }

    private function configuration(): GameAccountConfiguration
    {
        return $this->container->make(GameAccountConfiguration::class);
    }

    /** @return list<string> */
    private function columnListing(Connection $connection): array
    {
        /** @var list<string> $columns */
        $columns = $connection->getSchemaBuilder()->getColumnListing('accounts');

        return $columns;
    }

    private function hashPassword(string $plainPassword): string
    {
        $algorithm = config('tfs-game-driver.password_hash');

        if ($algorithm !== 'sha1') {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'The configured TFS password hashing strategy is not supported.',
            );
        }

        return sha1($plainPassword);
    }

    /** Build a 40-character value outside TFS's lowercase hexadecimal SHA-1 output space. */
    private function pendingEmailVerificationPassword(string $idempotencyKey): string
    {
        return '!'.substr(hash('sha256', $idempotencyKey), 0, 39);
    }

    private function validateIdentity(string $nickname, string $email): void
    {
        if ($nickname === '' || mb_strlen($nickname) > 32) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'The account name does not satisfy the TFS schema constraints.',
            );
        }

        $this->validateEmail($email);
    }

    private function validateEmail(string $email): void
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'The email address does not satisfy the TFS schema constraints.',
            );
        }
    }

    private function findAccount(string $column, string $value): ?GameAccountRecordData
    {
        try {
            return $this->recordFromRow(
                $this->readConnection()->table('accounts')->where($column, $value)->first(),
            );
        } catch (Throwable $exception) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::SourceUnavailable,
                'The TFS account database is unavailable.',
                $exception,
            );
        }
    }

    private function recordFromRow(mixed $row): ?GameAccountRecordData
    {
        if (! is_object($row)) {
            return null;
        }

        return new GameAccountRecordData(
            (string) ($row->id ?? ''),
            (string) ($row->name ?? ''),
            (string) ($row->email ?? ''),
        );
    }
}
