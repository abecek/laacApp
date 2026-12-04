<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameBridge\Contracts\GameBridgeProviderInterface;
use App\Application\GameBridge\Contracts\GameBridgeTransportInterface;
use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface as Bulk;
use App\Application\GameDriver\Contracts\GameCharacterCreationDiagnosticsInterface as Check;
use App\Application\GameDriver\Contracts\GameCharacterDeliveryReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterLifecycleInterface as Lifecycle;
use App\Application\GameDriver\Contracts\GameDeathSnapshotReaderInterface as Deaths;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface as Online;
use App\Application\GameDriver\Contracts\GameVocationCatalogInterface as Catalog;
use App\Application\GameDriver\Data\CharacterCreationDiagnosticData;
use App\Application\GameDriver\Data\CharacterDeletionTarget;
use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameCharacterDeathData;
use App\Application\GameDriver\Data\GameCharacterDeliveryData;
use App\Application\GameDriver\Data\GameCharacterTemplateData;
use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameSchemaValidationResultData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Contracts\GameGuildAuthorityInterface;
use App\Application\GameGuild\Contracts\GameGuildCreatorInterface;
use App\Application\GameGuild\Contracts\GameGuildLifecycleReaderInterface;
use App\Application\GameGuild\Contracts\GameGuildReaderInterface;
use App\Application\GameGuild\Contracts\GameGuildRecruitmentEligibilityInterface;
use App\Application\GameGuild\Contracts\GameGuildWarReaderInterface;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\Data\GuildCreationData;
use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Application\GameGuild\Data\GuildRecruitmentRequirementsData;
use App\Application\GameHouse\Contracts\GameHouseReaderInterface;
use App\Application\GameHouse\Contracts\GuildHouseTransferReader;
use App\Application\GameHouse\Contracts\HouseOwnershipHistoryReader;
use App\Application\GameHouse\Data\HouseSnapshotData;
use App\Application\ItemShop\Contracts\StandaloneParcelProviderInterface;
use App\Application\ItemShop\Contracts\StandaloneParcelTransportInterface;
use App\Domain\GameBan\Contracts\GameBanSourceInterface as Bans;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanHistoryRecord;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBan\GameBanSourceFailureException;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameCharacter\CharacterCreationRejectedException;
use App\Domain\GameCharacter\CharacterDeletionAction;
use App\Domain\GameCharacter\CharacterDeletionBlockedException;
use App\Domain\GameCharacter\CharacterDeletionRejectedException;
use App\Domain\GameCharacter\CharacterLimitReachedException;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameGuild\GuildActionRejectedException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\MultipleRecordsFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\RecordsNotFoundException;
use InvalidArgumentException;
use JsonException;
use Laac\TfsGameDriver\Bridge\DatabaseBridgeTransport;
use Laac\TfsGameDriver\Contracts\TfsCharacterCreationValidatorInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterCreatorInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterDeletionInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterSkillProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsGuildAuthorityInterface;
use Laac\TfsGameDriver\Contracts\TfsGuildCreatorInterface;
use Laac\TfsGameDriver\Contracts\TfsGuildHouseTransferReaderInterface;
use Laac\TfsGameDriver\Contracts\TfsGuildLifecycleReaderInterface;
use Laac\TfsGameDriver\Contracts\TfsGuildReaderInterface;
use Laac\TfsGameDriver\Contracts\TfsGuildRecruitmentEligibilityInterface;
use Laac\TfsGameDriver\Contracts\TfsHouseReaderInterface;
use Laac\TfsGameDriver\Contracts\TfsPublicVocationPolicyInterface;
use Laac\TfsGameDriver\ItemShop\TfsParcelMailbox;
use Laac\TfsGameDriver\TfsAccountIdentityPolicy;
use Laac\TfsGameDriver\TfsAccountImportReader;
use Laac\TfsGameDriver\TfsAccountSchemaProfile;
use Laac\TfsGameDriver\TfsCharacterBulkReader;
use Laac\TfsGameDriver\TfsGameDriver as Driver;
use Laac\TfsGameDriver\TfsWriteFailureClassifier;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Official TFS variant that truthfully adds the verified Nekiro character mapping.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.TooManyMethods") Profile facade delegates independent capability contracts to adapters.
 * @SuppressWarnings("PHPMD.ExcessiveClassComplexity") The capability facade delegates each feature to its adapter.
 */
final readonly class NekiroTfsGameDriver extends Driver implements
    Bans,
    Bulk,
    Catalog,
    Check,
    Deaths,
    GameBridgeProviderInterface,
    GameCharacterDeliveryReaderInterface,
    GameGuildAuthorityInterface,
    GameGuildCreatorInterface,
    GameGuildLifecycleReaderInterface,
    GameGuildReaderInterface,
    GameGuildRecruitmentEligibilityInterface,
    GameGuildWarReaderInterface,
    GameHouseReaderInterface,
    GuildHouseTransferReader,
    HouseOwnershipHistoryReader,
    Lifecycle,
    Online,
    StandaloneParcelProviderInterface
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
        private ?TfsCharacterCreatorInterface $characterCreator = null,
        private ?TfsCharacterCreationValidatorInterface $creationValidator = null,
        private ?TfsCharacterDeletionInterface $characterDeletion = null,
        private TfsGuildReaderInterface $guildReader = new NekiroGuildReader,
        private TfsGuildCreatorInterface $guildCreator = new NekiroGuildCreator,
        private TfsGuildAuthorityInterface $guildAuthority = new NekiroGuildAuthority,
        private TfsGuildRecruitmentEligibilityInterface $recruitmentCheck = new NekiroGuildRecruitmentEligibility,
        private TfsGuildLifecycleReaderInterface $lifecycleReader = new NekiroGuildLifecycleReader,
        private TfsHouseReaderInterface $houseReader = new NekiroHouseReader,
    ) {
        parent::__construct(
            $configuredProfile, $container, $failureClassifier, $importReader, $identityPolicy, $accountSchema,
        );
    }

    /**
     * @throws QueryException If the native house catalog cannot be read.
     * @throws RuntimeException If the full snapshot exceeds its safety bound.
     * @throws PDOException If the source transaction cannot begin, commit or roll back.
     * @throws Throwable If the source transaction lifecycle propagates another failure.
     */
    public function readHouses(int $maximumRows): HouseSnapshotData
    {
        return $this->houseReader->read($this->runtimeConnection(), $maximumRows);
    }

    /** @throws QueryException|RuntimeException|PDOException|Throwable If affected homes cannot be read. */
    public function readTransferredGuildHouses(string $commandId, int $maximumRows): HouseSnapshotData
    {
        if (! $this->houseReader instanceof TfsGuildHouseTransferReaderInterface) {
            throw new RuntimeException('The configured house reader does not support guild transfers.');
        }

        return $this->houseReader->readTransferred($this->runtimeConnection(), $commandId, $maximumRows);
    }

    /**
     * @return list<array{revision: string, previous: string|null, owner: string|null, at: int, representative: bool}>
     *
     * @throws QueryException If the native journal cannot be read.
     */
    public function readHouseOwnershipHistory(string $houseId): array
    {
        return $this->houseReader->history($this->runtimeConnection(), $houseId);
    }

    /**
     * @throws GuildActionRejectedException If current source eligibility rejects creation.
     * @throws QueryException If the source commit cannot be confirmed.
     * @throws RecordsNotFoundException If the required source leader rank is absent.
     * @throws MultipleRecordsFoundException If source leader ranks are ambiguous.
     * @throws PDOException If the source transaction cannot begin, commit or roll back.
     * @throws Throwable If the profile propagates a transaction lifecycle failure with an unconfirmed write outcome.
     */
    public function createGuild(GuildCreationData $request): string
    {
        return $this->guildCreator->create($this->runtimeConnection(), $request);
    }

    /**
     * @throws GuildActionRejectedException If current source requirements reject the character.
     * @throws QueryException If source eligibility cannot be read.
     * @throws InvalidArgumentException If the configured runtime source connection is invalid.
     */
    public function assertGuildCreationEligible(GuildCreationData $request): void
    {
        $this->guildCreator->assertEligible($this->runtimeConnection(), $request);
    }

    /**
     * Preflight recruitment through the read connection; atomic admission remains the bridge handler's responsibility.
     *
     * @throws GuildActionRejectedException If current source requirements are not met.
     * @throws QueryException If the source cannot be read.
     * @throws InvalidArgumentException If the configured source connection is invalid.
     */
    public function assertGuildRecruitmentEligible(GuildRecruitmentRequirementsData $requirements): void
    {
        $this->recruitmentCheck->assertEligible($this->readConnection(), $requirements);
    }

    /**
     * @throws QueryException If the source observation fails.
     * @throws RuntimeException If a complete membership cannot fit the configured bound.
     * @throws InvalidArgumentException If the source connection is invalid.
     * @throws PDOException If snapshot setup or commit fails.
     * @throws Throwable If transaction lifecycle listeners fail.
     */
    public function readGuildLifecycle(string $guildId, int $createdAt, int $maximum): ?GuildLifecycleSnapshotData
    {
        return $this->lifecycleReader->read($this->readConnection(), $guildId, $createdAt, $maximum);
    }

    /**
     * @throws QueryException If the source acknowledgement cannot be read.
     * @throws InvalidArgumentException If the read connection is invalid.
     */
    public function readGuildJoinTime(string $commandId, string $payloadHash): ?int
    {
        return $this->lifecycleReader->joinTime($this->readConnection(), $commandId, $payloadHash);
    }

    public function standaloneParcelTransport(): StandaloneParcelTransportInterface
    {
        return new TfsParcelMailbox($this->runtimeConnection());
    }

    /** @throws GameBridgeException If the profile's runtime SQL connection cannot be initialized. */
    public function bridgeTransport(): GameBridgeTransportInterface
    {
        try {
            return new DatabaseBridgeTransport($this->runtimeConnection());
        } catch (Throwable $exception) {
            throw new GameBridgeException('Game bridge runtime connection is unavailable.', previous: $exception);
        }
    }

    /**
     * @param  list<string>  $accountIds
     *
     * @throws QueryException If current engine guild authority cannot be read.
     */
    public function guildRole(string $guildId, array $accountIds, int $createdAt): string
    {
        return $this->guildAuthority->role($this->runtimeConnection(), $guildId, $accountIds, $createdAt);
    }

    /**
     * @param  list<string>  $accountIds
     * @return array<array-key, string>
     *
     * @throws QueryException If current source membership cannot be verified.
     */
    public function guildCharacterRoles(string $guildId, array $accountIds, int $createdAt): array
    {
        return $this->guildAuthority->characterRoles($this->runtimeConnection(), $guildId, $accountIds, $createdAt);
    }

    /**
     * Read profile-owned guild mappings without requiring portal ownership.
     *
     * @throws QueryException If guild tables cannot be read.
     * @throws RuntimeException If the complete snapshot exceeds the supplied bound.
     * @throws PDOException If the source snapshot transaction cannot begin, commit or roll back.
     * @throws Throwable If a profile snapshot transaction lifecycle listener propagates another failure.
     */
    public function readGuilds(int $maximumRows): GameGuildSnapshotData
    {
        return $this->guildReader->read($this->readConnection(), 'guilds', $maximumRows);
    }

    /**
     * Preserve historical guild identity at the time of each source-identified kill.
     *
     * @throws QueryException If war tables cannot be read.
     * @throws RuntimeException If the complete snapshot exceeds the supplied bound.
     * @throws PDOException If the source snapshot transaction cannot begin, commit or roll back.
     * @throws Throwable If a profile snapshot transaction lifecycle listener propagates another failure.
     */
    public function readGuildWars(int $maximumRows): GameGuildSnapshotData
    {
        return $this->guildReader->read($this->readConnection(), 'guild_wars', $maximumRows);
    }

    /**
     * @return list<GameBanRecord>
     *
     * @throws GameBanSourceFailureException If the independent account-ban snapshot cannot be read.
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
     * @throws GameBanSourceFailureException If the bounded engine ban history cannot be read.
     */
    public function readAccountBanHistory(int $limit): array
    {
        return $this->banCall(fn (): array => $this->bans->history($this->readConnection(), $limit));
    }

    /** @throws GameBanSourceFailureException If the engine ban state cannot be read. */
    public function readAccountBan(string $accountId): ?GameBanRecord
    {
        return $this->banCall(fn (): ?GameBanRecord => $this->bans->current($this->readConnection(), $accountId));
    }

    /** @throws GameBanSourceFailureException If the engine identity cannot be read. */
    public function readBanIdentity(string $accountId): ?GameBanIdentity
    {
        return $this->banCall(fn (): ?GameBanIdentity => $this->bans->identity($this->readConnection(), $accountId));
    }

    /**
     * Revalidate the target under the engine transaction; a missing confirmation is never a safe retry.
     *
     * @throws GameBanConflictException If the verified identity or source state no longer permits the transition.
     * @throws GameBanSourceFailureException If the engine transaction result cannot be confirmed.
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
                GameDriverCapability::GuildSnapshotRead,
                GameDriverCapability::HouseSnapshotRead,
                GameDriverCapability::GuildCreate,
                GameDriverCapability::GuildWarSnapshotRead,
                GameDriverCapability::CharacterCreate,
                GameDriverCapability::CharacterDelete,
                GameDriverCapability::StandaloneParcelDelivery,
            ],
        );
    }

    /**
     * Inspect the profile-owned source using runtime credentials without changing its deletion state.
     *
     * @throws RuntimeException If the source or deletion adapter is unavailable.
     * @throws CharacterDeletionRejectedException If source identity or an existing marker rejects scheduling.
     * @throws CharacterDeletionBlockedException If online status or protected dependencies reject scheduling.
     */
    public function deletionFingerprint(CharacterDeletionTarget $target): string
    {
        if ($this->characterDeletion === null) {
            throw new RuntimeException('Character deletion is not configured.');
        }

        return $this->characterDeletion->fingerprint($this->runtimeConnection(), $target);
    }

    /**
     * Apply the profile-owned guarded deletion transition using runtime credentials.
     *
     * @throws RuntimeException If a source statement/commit cannot be confirmed.
     * @throws CharacterDeletionRejectedException If source identity, fingerprint or marker no longer matches.
     * @throws CharacterDeletionBlockedException If online status or dependencies prevent marking or purging.
     */
    public function changeCharacterDeletion(CharacterDeletionTarget $target, CharacterDeletionAction $action): void
    {
        if ($this->characterDeletion === null) {
            throw new RuntimeException('Character deletion is not configured.');
        }
        $this->characterDeletion->change($this->runtimeConnection(), $target, $action);
    }

    /**
     * @return array<string, GameCharacterTemplateData> Public presentation only.
     *
     * @throws JsonException If JSON is malformed.
     * @throws RuntimeException If templates are invalid.
     */
    public function characterTemplates(): array
    {
        return $this->characterCreator?->choices() ?? [];
    }

    /**
     * Inspect profile-owned creation settings; only an explicit probe opens the runtime connection, read-only.
     *
     * @throws RuntimeException If the runtime source connection cannot be inspected.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function characterCreationDiagnostic(bool $checkDatabase = false): CharacterCreationDiagnosticData
    {
        if ($this->creationValidator === null) {
            return new CharacterCreationDiagnosticData('unavailable', 0, [
                'The configured custom character creator does not provide configuration diagnostics.',
            ]);
        }

        return $this->creationValidator->inspect($checkDatabase ? $this->runtimeConnection() : null);
    }

    /**
     * Create through the profile adapter and expose known source rejections distinctly from uncertain writes.
     *
     * @throws RuntimeException If configured source creation cannot be confirmed.
     * @throws CharacterCreationRejectedException If source checks reject creation before commit.
     * @throws CharacterLimitReachedException If the source account has no available character slots.
     */
    public function createCharacter(string $accountId, string $accountName, string $email,
        string $name, int $sex, string $template, int $maximum): string
    {
        if ($this->characterCreator === null) {
            throw new RuntimeException('Character creation is not configured.');
        }

        return $this->characterCreator->create($this->runtimeConnection(), $accountId, $accountName, $email,
            $name, $sex, $template, $maximum);
    }

    /**
     * Read only the linked account; never use a global bulk cursor or silently truncate it.
     *
     * @return list<GameCharacterData>
     *
     * @throws RuntimeException If the complete source snapshot cannot be read.
     */
    public function readAccountCharacters(string $accountId): array
    {
        $items = [];
        $cursor = null;
        do {
            $batch = $this->characterReader->read($this->readConnection(), $cursor, 500, $accountId);
            $items = [...$items, ...$batch->characters];
            $cursor = $batch->nextCursor;
            if (count($items) > 10_000) {
                throw new RuntimeException('The account character snapshot exceeds its safety bound.');
            }
        } while (! $batch->complete);

        return $items;
    }

    /**
     * Read the recipient's town and level using the read-only source connection.
     *
     * @throws QueryException If the character or town cannot be read.
     */
    public function readCharacterDelivery(string $accountId, string $characterId): ?GameCharacterDeliveryData
    {
        $connection = $this->readConnection();
        $query = $connection->table('players')
            ->where('players.id', $characterId)
            ->where('players.account_id', $accountId)
            ->where('players.deletion', 0)
            ->select('players.town_id', 'players.level');
        if ($connection->getSchemaBuilder()->hasTable('towns')) {
            $query->leftJoin('towns', 'towns.id', '=', 'players.town_id')->addSelect('towns.name AS town_name');
        }

        $character = $query->first();

        return $character === null ? null : new GameCharacterDeliveryData(
            (int) $character->town_id,
            $character->town_name ?? null,
            (int) $character->level,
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
     * @throws GameBanConflictException When the target is explicitly rejected before commit.
     * @throws GameBanSourceFailureException When a source operation cannot be confirmed.
     */
    private function banCall(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (PDOException|QueryException $exception) {
            throw new GameBanSourceFailureException(
                'The game ban source result could not be confirmed.', previous: $exception);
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
