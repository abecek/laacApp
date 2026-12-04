<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameAccount\Exceptions\AccountMakerSetupException;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\GameAccountConfiguration;
use App\Application\GameDriver\Contracts\GameDriverSchemaInspectorInterface as Schema;
use App\Application\GameDriver\Data\GameSchemaValidationResultData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameAccount\Contracts\GameAccountBulkReaderInterface as BulkRead;
use App\Domain\GameAccount\Contracts\GameAccountEmailUpdaterInterface as Email;
use App\Domain\GameAccount\Contracts\GameAccountLookupInterface as Lookup;
use App\Domain\GameAccount\Contracts\GameAccountMigrationLookupInterface as Link;
use App\Domain\GameAccount\Contracts\GameAccountPasswordUpdaterInterface as Password;
use App\Domain\GameAccount\Contracts\GameAccountProvisionerInterface as Provision;
use App\Domain\GameAccount\Contracts\PendingGameLoginBlockInterface as LoginBlock;
use App\Domain\GameAccount\GameAccountBatchData;
use App\Domain\GameAccount\GameAccountCursorData;
use App\Domain\GameAccount\GameAccountEmailChangeRequest;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountLinkSelector;
use App\Domain\GameAccount\GameAccountPasswordChangeRequest;
use App\Domain\GameAccount\GameAccountProvisioningCredentialState;
use App\Domain\GameAccount\GameAccountProvisioningRequest;
use App\Domain\GameAccount\GameAccountProvisioningResult;
use App\Domain\GameAccount\GameAccountRecordData;
use App\Domain\GameDriver\Contracts\GameDriverInterface as Driver;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Throwable;

/**
 * Official account writer for the explicitly supported TFS schema profiles.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
readonly class TfsGameDriver implements BulkRead, Driver, Email, Link, LoginBlock, Lookup, Password, Provision, Schema
{
    public function __construct(
        private string $configuredProfile,
        private Container $container,
        private TfsWriteFailureClassifier $failureClassifier,
        private TfsAccountImportReader $importReader,
        private TfsAccountIdentityPolicy $identityPolicy,
        private ?TfsAccountSchemaProfile $accountSchema = null,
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
            profile: $this->accountSchema === null ? $profile->value : $this->configuredProfile,
            capabilities: [
                GameDriverCapability::AccountLookup,
                GameDriverCapability::AccountBulkRead,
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
                profile: $this->accountSchema === null ? $profile->value : $this->configuredProfile,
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
        $this->identityPolicy->validateIdentity($request->nickname, $request->email);
        $profile = $this->profile();
        $passwordHash = $request->credentialState === GameAccountProvisioningCredentialState::PendingEmailVerification
            ? $this->identityPolicy->pendingEmailVerificationPassword($request->idempotencyKey)
            : $this->identityPolicy->hashPassword($request->plainPassword);

        try {
            $connection = $this->provisioningConnection();

            return $connection->transaction(function () use (
                $connection,
                $request,
                $profile,
                $passwordHash,
            ): GameAccountProvisioningResult {
                $existing = $connection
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

                $id = $connection->table('accounts')->insertGetId($values);

                return new GameAccountProvisioningResult((string) $id);
            });
        } catch (GameAccountOperationException $exception) {
            throw $exception;
        } catch (QueryException $exception) {
            $category = $this->failureClassifier->classify($exception);
            if ($category === GameAccountFailureCategory::RuntimeWriteDenied) {
                throw new AccountMakerSetupException($category, 'TFS denied SQL access during account registration. '
                    .'Check the game_runtime credentials and the account-table grants, including SELECT and INSERT. '
                    .'See docs/game-account-integration.md.', $exception);
            }
            throw new GameAccountOperationException(
                $category,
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
        $this->identityPolicy->validateEmail($request->email);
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

    /**
     * @return list<GameAccountRecordData>
     *
     * @throws GameAccountOperationException If the source lookup fails.
     */
    public function findGameAccountsForMigration(GameAccountLinkSelector $selector, string $value): array
    {
        return $this->importReader->findForMigration($this->readConnection(), $selector, $value);
    }

    /** Delegate bounded account enumeration so the paging concern stays out of this class. */
    public function readGameAccountBulkBatch(?GameAccountCursorData $cursor, int $limit): GameAccountBatchData
    {
        return $this->importReader->read($this->readConnection(), $this->profile(), $cursor, $limit);
    }

    public function updateGameAccountPassword(GameAccountPasswordChangeRequest $request): void
    {
        $this->updateAccount($request->externalAccountId, [
            'password' => $this->identityPolicy->hashPassword($request->plainPassword),
        ]);
    }

    protected function readConnection(): Connection
    {
        return $this->database()->connection('game');
    }

    protected function runtimeConnection(): Connection
    {
        return $this->database()->connection($this->configuration()->runtimeConnectionName());
    }

    /** Identify an incomplete registration setup before starting the game transaction. */
    private function provisioningConnection(): Connection
    {
        try {
            return $this->runtimeConnection();
        } catch (InvalidArgumentException $exception) {
            throw new AccountMakerSetupException(GameAccountFailureCategory::ConfigurationInvalid,
                'The TFS runtime connection for registration is not configured correctly. '
                .'Check the game_runtime connection and GAME_DB_RUNTIME_USERNAME in the deployment settings.',
                $exception);
        }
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
        return $this->accountSchema ?? TfsAccountSchemaProfile::configured($this->configuredProfile);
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

        return $profile;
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
            isset($row->premium_ends_at) ? (int) $row->premium_ends_at : null,
        );
    }
}
