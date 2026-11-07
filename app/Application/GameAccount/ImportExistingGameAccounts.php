<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Data\GameAccountImportResult;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\GameAccount\Contracts\GameAccountBulkReaderInterface;
use App\Domain\GameAccount\GameAccountBatchData;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountImportRecordData;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountOperationType;
use App\Domain\GameAccount\GameAccountReconstructionConflict;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\UserGameAccountLink;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * Import pre-existing engine accounts into the neutral reconstruction table.
 *
 * The sweep never creates a LAAC identity. It records what the engine currently holds, classifies each
 * record, and leaves delivery to the separate bounded queue, so an operator can review conflicts before
 * any player is contacted.
 *
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class ImportExistingGameAccounts
{
    public function __construct(
        private GameAccountConfiguration $configuration,
        private GameAccountReconstructionConfiguration $reconstructionConfig,
        private ResolveActiveGameDriver $driverResolver,
        private GameAccountBatchValidator $batchValidator,
        private GameAccountImportLock $lock,
        private ClassifyGameAccountReconstructions $classifier,
        private CreateGameAccountReconstructionToken $tokens,
        private GameAccountOperationsLogger $logger,
        private DatabaseManager $databaseManager,
    ) {}

    /**
     * Run one exclusive sweep and report bounded counters.
     *
     * A dry run performs the same work inside a transaction that is rolled back at the end. That is
     * deliberate rather than a shortcut: duplicate-address detection can only be exact once every
     * observed account is present, so a preview that skipped persistence would have to guess.
     *
     * @throws Throwable
     */
    public function import(bool $dryRun = false): GameAccountImportResult
    {
        $startedAt = hrtime(true);
        $serverKey = (string) config('game-driver.server_key');
        $operation = $this->createImportOperation(
            $serverKey,
            (string) config('game-driver.driver'),
            (string) config('game-driver.profile'),
        );
        $connection = $this->databaseManager->connection('app');

        try {
            $driver = $this->requireReader();
            $descriptor = $driver->descriptor();
            $lock = $this->lock->acquire($serverKey);

            if ($lock === null) {
                throw new GameAccountOperationException(
                    GameAccountFailureCategory::OperationInProgress,
                    'Another game-account import is already running for this server.',
                );
            }

            try {
                if ($dryRun) {
                    $connection->beginTransaction();
                }

                try {
                    $counters = $this->sweep($serverKey, $driver);
                } finally {
                    if ($dryRun) {
                        $connection->rollBack();
                    }
                }
            } finally {
                $lock->release();
            }

            $result = new GameAccountImportResult(
                read: $counters['read'],
                created: $counters['created'],
                refreshed: $counters['refreshed'],
                skippedTerminal: $counters['skippedTerminal'],
                skippedLinkSent: $counters['skippedLinkSent'],
                ready: $counters['ready'],
                conflicts: $counters['conflicts'],
                noContact: $counters['noContact'],
                excluded: $counters['excluded'],
                skippedExistingUser: $counters['skippedExistingUser'],
                skippedAlreadyLinked: $counters['skippedLinked'],
                dryRun: $dryRun,
                durationMs: max(0, (int) floor((hrtime(true) - $startedAt) / 1_000_000)),
            );
            $this->completeImportOperation($operation, $result->durationMs);
            $this->safelyLog(fn () => $this->logger->reconstructionImportCompleted(
                $serverKey,
                $descriptor->key,
                $descriptor->profile,
                $dryRun,
                $result->read,
                $result->requiresAttention(),
                $result->durationMs,
            ));

            return $result;
        } catch (Throwable $exception) {
            $this->failImportOperation($operation, $exception);

            throw $exception;
        }
    }

    /**
     * Enumerate, classify, and re-check already-delivered records.
     *
     * @return array<string, int>
     *
     * @throws GameAccountOperationException when the driver returns an unusable batch or repeats a cursor
     * @throws Throwable when a persistence step fails
     */
    private function sweep(string $serverKey, GameAccountBulkReaderInterface&GameDriverInterface $driver): array
    {
        $observed = $this->enumerate($serverKey, $driver);
        $classification = $this->classifier->classify($serverKey);
        $observed['demotedDelivered'] = $this->demoteDeliveredDuplicates($serverKey);

        return [
            ...$observed,
            'ready' => $classification->ready,
            'conflicts' => $classification->conflicts + $observed['demotedDelivered'],
            'noContact' => $classification->noContact,
            'excluded' => $classification->excluded,
            'skippedExistingUser' => $classification->deletedExistingUser,
        ];
    }

    /**
     * Walk the driver cursor and record every observed account as unclassified.
     *
     * @return array<string, int>
     *
     * @throws GameAccountOperationException when a batch exceeds the requested limit, carries a blank or
     *                                       duplicate identifier, fails to advance, or repeats a cursor
     *                                       already seen in this sweep
     * @throws Throwable when a per-batch transaction fails
     */
    private function enumerate(
        string $serverKey,
        GameAccountBulkReaderInterface&GameDriverInterface $driver,
    ): array {
        $limit = $this->reconstructionConfig->importBatchSize();
        $descriptor = $driver->descriptor();
        $cursor = null;
        $seenCursors = [];
        $read = $created = $refreshed = $skippedTerminal = $skippedLinkSent = $skippedLinked = 0;

        do {
            $batch = $driver->readGameAccountBulkBatch($cursor, $limit);
            $this->batchValidator->accountBatch($batch, $cursor, $limit);
            $read += count($batch->accounts);
            $increments = $this->recordObservedBatch($serverKey, $descriptor, $batch);
            $created += $increments['created'];
            $refreshed += $increments['refreshed'];
            $skippedTerminal += $increments['skippedTerminal'];
            $skippedLinkSent += $increments['skippedLinkSent'];
            $skippedLinked += $increments['skippedLinked'];
            $cursor = $batch->nextCursor;

            if ($cursor !== null) {
                if (isset($seenCursors[$cursor->value])) {
                    throw new GameAccountOperationException(
                        GameAccountFailureCategory::DriverApiIncompatible,
                        'The game driver repeated an account enumeration cursor.',
                    );
                }

                $seenCursors[$cursor->value] = true;
            }
        } while (! $batch->complete);

        return [
            'read' => $read,
            'created' => $created,
            'refreshed' => $refreshed,
            'skippedTerminal' => $skippedTerminal,
            'skippedLinkSent' => $skippedLinkSent,
            'skippedLinked' => $skippedLinked,
        ];
    }

    /**
     * Persist one observed batch inside a single local transaction.
     *
     * @return array<string, int>
     *
     * @throws Throwable when the transaction fails
     */
    private function recordObservedBatch(
        string $serverKey,
        GameDriverDescriptor $descriptor,
        GameAccountBatchData $batch,
    ): array {
        $increments = [
            'created' => 0,
            'refreshed' => 0,
            'skippedTerminal' => 0,
            'skippedLinkSent' => 0,
            'skippedLinked' => 0,
        ];

        $this->databaseManager->connection('app')->transaction(function () use (
            $serverKey,
            $descriptor,
            $batch,
            &$increments,
        ): void {
            $externalIds = array_map(
                static fn (GameAccountImportRecordData $a): string => $a->externalAccountId,
                $batch->accounts,
            );
            $linked = array_fill_keys(
                UserGameAccountLink::query()
                    ->where('server_key', $serverKey)
                    ->whereIn('external_account_id', $externalIds)
                    ->pluck('external_account_id')
                    ->all(),
                true,
            );
            $existing = GameAccountReconstruction::query()
                ->where('server_key', $serverKey)
                ->whereIn('external_account_id', $externalIds)
                ->get()
                ->keyBy('external_account_id');

            foreach ($batch->accounts as $account) {
                $record = $existing->get($account->externalAccountId);

                if (! $record instanceof GameAccountReconstruction) {
                    // An account that already has a neutral link is not a reconstruction candidate.
                    // Recording one would grow this table alongside `users` and would make the
                    // requires-attention counter permanently non-zero on a live installation.
                    if (isset($linked[$account->externalAccountId])) {
                        $increments['skippedLinked']++;

                        continue;
                    }

                    $this->createRecord($serverKey, $descriptor->key, $descriptor->profile, $account);
                    $increments['created']++;

                    continue;
                }

                if ($record->status->isTerminal()) {
                    $record->forceFill(['last_imported_at' => now()])->save();
                    $increments['skippedTerminal']++;

                    continue;
                }

                if ($record->status === GameAccountReconstructionStatus::Completing) {
                    $record->forceFill(['last_imported_at' => now()])->save();
                    $increments['skippedLinkSent']++;

                    continue;
                }

                if ($record->status === GameAccountReconstructionStatus::LinkSent) {
                    if ($this->materiallyChanged($record, $account)) {
                        $this->tokens->revokeActiveTokens($record);
                        $this->refreshObservedFields($record, $account, resetStatus: true);
                        $increments['refreshed']++;

                        continue;
                    }

                    $this->refreshObservedFields($record, $account, resetStatus: false);
                    $increments['skippedLinkSent']++;

                    continue;
                }

                $this->refreshObservedFields($record, $account, resetStatus: true);
                $increments['refreshed']++;
            }
        });

        return $increments;
    }

    /** @throws Throwable when the insert fails */
    private function createRecord(
        string $serverKey,
        string $driverKey,
        string $driverProfile,
        GameAccountImportRecordData $account,
    ): void {
        GameAccountReconstruction::query()->create([
            'server_key' => $serverKey,
            'driver_key' => $driverKey,
            'driver_profile' => $driverProfile,
            'external_account_id' => $account->externalAccountId,
            'account_name' => $account->nickname,
            'account_name_normalized' => $this->normalize($account->nickname),
            'email' => $account->email,
            'email_normalized' => $this->normalizedEmail($account->email),
            'privileged' => $account->privileged,
            'status' => GameAccountReconstructionStatus::Imported,
            'conflict_reason' => null,
            'imported_at' => now(),
            'last_imported_at' => now(),
        ]);
    }

    /**
     * Refresh the fields the engine owns, optionally queueing the record for re-classification.
     *
     * A record whose link is already in a mailbox keeps its status here: completion-time preflight is
     * the authoritative check for it, and resetting the status would make the send queue reissue a
     * second live link.
     *
     * @throws Throwable when the update fails
     */
    private function refreshObservedFields(
        GameAccountReconstruction $record,
        GameAccountImportRecordData $account,
        bool $resetStatus,
    ): void {
        $values = [
            'account_name' => $account->nickname,
            'account_name_normalized' => $this->normalize($account->nickname),
            'email' => $account->email,
            'email_normalized' => $this->normalizedEmail($account->email),
            'privileged' => $account->privileged,
            'last_imported_at' => now(),
        ];

        if ($resetStatus) {
            $values['status'] = GameAccountReconstructionStatus::Imported;
            $values['conflict_reason'] = null;
        }

        $record->forceFill($values)->save();
    }

    private function materiallyChanged(
        GameAccountReconstruction $record,
        GameAccountImportRecordData $account,
    ): bool {
        return $record->account_name_normalized !== $this->normalize($account->nickname)
            || $record->email_normalized !== $this->normalizedEmail($account->email)
            || $record->privileged !== $account->privileged;
    }

    private function createImportOperation(
        string $serverKey,
        string $driverKey,
        string $driverProfile,
    ): GameAccountOperation {
        $uuid = (string) str()->uuid();

        return GameAccountOperation::query()->create([
            'operation_uuid' => $uuid,
            'idempotency_key' => hash('sha256', GameAccountOperationType::Import->value.'|'.$serverKey.'|'.$uuid),
            'server_key' => $serverKey,
            'driver_key' => $driverKey,
            'driver_profile' => $driverProfile,
            'operation_type' => GameAccountOperationType::Import,
            'status' => GameAccountOperationStatus::Prepared,
            'started_at' => now(),
        ]);
    }

    private function completeImportOperation(GameAccountOperation $operation, int $durationMs): void
    {
        $operation->forceFill([
            'status' => GameAccountOperationStatus::Completed,
            'completed_at' => now(),
            'duration_ms' => $durationMs,
        ])->save();
    }

    private function failImportOperation(GameAccountOperation $operation, Throwable $exception): void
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
        $this->safelyLog(fn () => $this->logger->failed(
            $operation->operation_uuid,
            null,
            GameAccountOperationType::Import,
            $category,
            $durationMs,
            $exception::class,
        ));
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
     * Park already-delivered records that have become part of a shared-address group.
     *
     * A duplicate discovered after delivery makes an outstanding link unsafe, because the address can no
     * longer be attributed to one engine account. The link is revoked rather than left usable.
     *
     * @throws Throwable when revoking a link or saving the demoted record fails
     */
    private function demoteDeliveredDuplicates(string $serverKey): int
    {
        $delivered = GameAccountReconstruction::query()
            ->where('server_key', $serverKey)
            ->where('status', GameAccountReconstructionStatus::LinkSent->value)
            ->whereNotNull('email_normalized')
            ->get();

        if ($delivered->isEmpty()) {
            return 0;
        }

        $shared = $this->sharedAddresses($serverKey, $delivered->pluck('email_normalized')->all());
        $demoted = 0;

        foreach ($delivered as $record) {
            if (! isset($shared[(string) $record->email_normalized])) {
                continue;
            }

            $this->tokens->revokeActiveTokens($record);
            $record->forceFill([
                'status' => GameAccountReconstructionStatus::Conflict,
                'conflict_reason' => GameAccountReconstructionConflict::DuplicateEmail,
            ])->save();
            $demoted++;
        }

        return $demoted;
    }

    /**
     * @param  array<int, mixed>  $addresses
     * @return array<string, true>
     */
    private function sharedAddresses(string $serverKey, array $addresses): array
    {
        $candidates = array_values(array_unique(array_filter($addresses, 'is_string')));

        if ($candidates === []) {
            return [];
        }

        $counts = array_count_values(array_filter(
            GameAccountReconstruction::query()
                ->where('server_key', $serverKey)
                ->whereIn('email_normalized', $candidates)
                ->where('status', '!=', GameAccountReconstructionStatus::Revoked->value)
                ->pluck('email_normalized')
                ->all(),
            'is_string',
        ));

        return array_fill_keys(
            array_keys(array_filter($counts, static fn (int $count): bool => $count > 1)),
            true,
        );
    }

    /**
     * Resolve the active driver and require it to support bounded account enumeration.
     *
     * @throws GameAccountOperationException when integration is disabled, the driver cannot be resolved,
     *                                       or it does not declare and implement account enumeration
     */
    private function requireReader(): GameAccountBulkReaderInterface&GameDriverInterface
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
                'Game-account import cannot resolve the configured driver.',
                $exception,
            );
        }

        // Narrow with a positive check so the intersection return type needs no inference from a negation.
        if ($driver instanceof GameAccountBulkReaderInterface
            && $driver->descriptor()->supports(GameDriverCapability::AccountBulkRead)
        ) {
            return $driver;
        }

        throw new GameAccountOperationException(
            GameAccountFailureCategory::CapabilityNotSupported,
            'The configured game driver cannot enumerate existing accounts.',
        );
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    private function normalizedEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $normalized = $this->normalize($email);

        // An address the engine stored but that cannot be mailed must not look contactable.
        return filter_var($normalized, FILTER_VALIDATE_EMAIL) === false ? null : $normalized;
    }
}
