<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface as BulkReader;
use App\Application\GameDriver\Contracts\GameDeathSnapshotReaderInterface as Deaths;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface as Online;
use App\Application\GameDriver\Contracts\GameVocationCatalogInterface as Catalog;
use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameCharacterDeathData;
use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameSchemaValidationResultData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameBan\Contracts\GameBanSourceInterface as Bans;
use App\Domain\GameBan\GameBanConflict;
use App\Domain\GameBan\GameBanHistoryRecord;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBan\GameBanSourceFailure;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterSkillProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsPublicVocationPolicyInterface;
use Laac\TfsGameDriver\TfsAccountIdentityPolicy;
use Laac\TfsGameDriver\TfsAccountImportReader;
use Laac\TfsGameDriver\TfsAccountSchemaProfile;
use Laac\TfsGameDriver\TfsCharacterBulkReader;
use Laac\TfsGameDriver\TfsGameDriver;
use Laac\TfsGameDriver\TfsWriteFailureClassifier;
use PDOException;
use Throwable;

/**
 * Official TFS variant that truthfully adds the verified Nekiro character mapping.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
final readonly class NekiroTfsGameDriver extends TfsGameDriver implements Bans, BulkReader, Catalog, Deaths, Online
{
    /**
     * Explicit profile composition keeps schema, vocation, skill, and reader contracts replaceable.
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    public function __construct(
        string $configuredProfile,
        Container $container,
        TfsWriteFailureClassifier $failureClassifier,
        TfsAccountImportReader $importReader,
        TfsAccountIdentityPolicy $identityPolicy,
        private TfsCharacterSchemaProfileInterface $characterSchema,
        private TfsPublicVocationPolicyInterface $publicVocations,
        private TfsCharacterBulkReader $characterReader,
        private NekiroTfsOnlineSnapshotReader $onlineReader,
        private ?TfsCharacterSkillProfileInterface $skills = null,
        ?TfsAccountSchemaProfile $accountSchema = null,
        private NekiroTfsDeathSnapshotReader $deathReader = new NekiroTfsDeathSnapshotReader,
        private NekiroAccountBans $bans = new NekiroAccountBans,
    ) {
        parent::__construct(
            $configuredProfile, $container, $failureClassifier, $importReader, $identityPolicy, $accountSchema,
        );
    }

    /** @return list<GameBanRecord> */
    /**
     * @return list<GameBanRecord>
     *
     * @throws GameBanSourceFailure If the independent account-ban snapshot cannot be read.
     */
    public function readAccountBans(int $timestamp, int $limit): array
    {
        return $this->banCall(fn (): array => $this->bans->snapshot($this->readConnection(), $timestamp, $limit));
    }

    /**
     * Read historical source rows without treating their actual end as a planned expiry.
     *
     * @return list<GameBanHistoryRecord>
     *
     * @throws GameBanSourceFailure If the bounded engine ban history cannot be read.
     */
    public function readAccountBanHistory(int $limit): array
    {
        return $this->banCall(fn (): array => $this->bans->history($this->readConnection(), $limit));
    }

    /** @throws GameBanSourceFailure If the engine ban state cannot be read. */
    public function readAccountBan(string $accountId): ?GameBanRecord
    {
        return $this->banCall(fn (): ?GameBanRecord => $this->bans->current($this->readConnection(), $accountId));
    }

    /** @throws GameBanSourceFailure If the engine identity cannot be read. */
    public function readBanIdentity(string $accountId): ?GameBanIdentity
    {
        return $this->banCall(fn (): ?GameBanIdentity => $this->bans->identity($this->readConnection(), $accountId));
    }

    /**
     * Revalidate the target under the engine transaction; a missing confirmation is never a safe retry.
     *
     * @throws GameBanConflict If the verified identity or source state no longer permits the transition.
     * @throws GameBanSourceFailure If the engine transaction result cannot be confirmed.
     */
    public function writeAccountBan(GameBanIdentity $identity, ?GameBanRecord $before, ?GameBanRecord $after): void
    {
        $this->banCall(fn () => $this->bans->write($this->runtimeConnection(), $identity, $before, $after));
    }

    public function descriptor(): GameDriverDescriptor
    {
        $descriptor = parent::descriptor();

        return new GameDriverDescriptor(
            key: $descriptor->key,
            name: $descriptor->name,
            packageName: $descriptor->packageName,
            version: $descriptor->version,
            apiVersion: $descriptor->apiVersion,
            profile: $descriptor->profile,
            capabilities: [
                ...$descriptor->capabilities,
                GameDriverCapability::CharacterBulkRead,
                GameDriverCapability::OnlineSnapshotRead,
                GameDriverCapability::DeathSnapshotRead,
                GameDriverCapability::AccountBanManagement,
            ],
        );
    }

    /** Expose the active profile's configured mappings without opening a source connection. */
    public function vocationCatalog(): array
    {
        return $this->publicVocations->vocationCatalog();
    }

    public function readCharacterBulkBatch(
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameCharacterBatchData {
        return $this->characterReader->read($this->readConnection(), $cursor, $limit);
    }

    /** Inspect both account and player tables because this profile advertises both contracts. */
    public function inspectGameSchema(): GameSchemaValidationResultData
    {
        $accountResult = parent::inspectGameSchema();

        try {
            $schema = $this->readConnection()->getSchemaBuilder();
            $hasPlayers = $schema->hasTable('players');
            $columns = $hasPlayers ? $schema->getColumnListing('players') : [];
            $required = [...$this->characterSchema->requiredColumns(), ...($this->skills?->readColumns() ?? [])];
            $missing = array_values(array_diff($required, $columns));
            sort($columns);
            $issues = $accountResult->issueCodes;

            if (! $schema->hasTable('players_online')) {
                $issues[] = 'players_online.table_missing';
            } elseif (! $schema->hasColumn('players_online', 'player_id')) {
                $issues[] = 'players_online.required_columns_missing';
            }

            if (! $hasPlayers) {
                $issues[] = 'players.table_missing';
            } elseif ($missing !== []) {
                $issues[] = 'players.required_columns_missing';
            }

            try {
                $this->publicVocations->ensureIsValid();
            } catch (GameDriverOperationException) {
                $issues[] = 'vocations.file_invalid';
            }

            $deathColumns = $schema->getColumnListing('player_deaths');
            $issues = [...$issues, ...$this->deathSchemaIssues($deathColumns)];
            sort($deathColumns);
            $fingerprint = implode('|', [$accountResult->fingerprint, ...$columns, ':deaths:', ...$deathColumns]);

            return new GameSchemaValidationResultData(
                compatible: $accountResult->compatible && $issues === [],
                profile: $accountResult->profile,
                fingerprint: hash('sha256', $fingerprint),
                issueCodes: array_values(array_unique($issues)),
            );
        } catch (Throwable $exception) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::SourceUnavailable,
                'The TFS character schema could not be inspected.',
                $exception,
            );
        }
    }

    public function readOnlineSnapshotBatch(?GameSyncCursorData $cursor, int $limit): GameOnlineBatchData
    {
        return $this->onlineReader->read($this->readConnection(), $cursor, $limit);
    }

    /**
     * Read both history windows from the source without requiring a vocation catalog.
     *
     * @return iterable<GameCharacterDeathData>
     *
     * @throws GameDriverOperationException When the source query or data is invalid.
     */
    public function readDeathSnapshot(int $globalLimit, int $perCharacterLimit, int $maximumRows): iterable
    {
        return $this->deathReader->read($this->readConnection(), $globalLimit, $perCharacterLimit, $maximumRows);
    }

    /**
     * Translate SQL failures into a safe contract error without claiming that a transaction was rolled back.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $operation
     * @return TResult
     *
     * @throws GameBanConflict When the target is explicitly rejected before commit.
     * @throws GameBanSourceFailure When a source operation cannot be confirmed.
     */
    private function banCall(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (PDOException|QueryException $exception) {
            throw new GameBanSourceFailure('The game ban source result could not be confirmed.', previous: $exception);
        }
    }

    /** @param list<string> $columns @return list<string> */
    private function deathSchemaIssues(array $columns): array
    {
        if ($columns === []) {
            return ['player_deaths.table_missing'];
        }

        return array_diff(NekiroTfsDeathSnapshotReader::COLUMNS, $columns) === []
            ? [] : ['player_deaths.required_columns_missing'];
    }
}
