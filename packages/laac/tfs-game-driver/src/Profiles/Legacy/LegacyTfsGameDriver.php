<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use App\Application\GameBridge\Contracts\GameBridgeProviderInterface;
use App\Application\GameBridge\Contracts\GameBridgeTransportInterface;
use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterCreationDiagnosticsInterface;
use App\Application\GameDriver\Contracts\GameCharacterDeliveryReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterLifecycleInterface;
use App\Application\GameDriver\Contracts\GameDeathSnapshotReaderInterface;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface;
use App\Application\GameDriver\Contracts\GameVocationCatalogInterface;
use App\Application\GameDriver\Data\CharacterCreationDiagnosticData;
use App\Application\GameDriver\Data\CharacterDeletionTarget;
use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameCharacterDeliveryData;
use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameSchemaValidationResultData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameOnlineConfiguration;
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
use App\Domain\GameBan\Contracts\GameBanSourceInterface;
use App\Domain\GameBan\GameBanHistoryRecord;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBan\GameBanSourceFailureException;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameCharacter\CharacterDeletionAction;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Laac\TfsGameDriver\Bridge\DatabaseBridgeTransport;
use Laac\TfsGameDriver\ItemShop\TfsParcelMailbox;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterCreationProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsPublicVocationPolicy;
use Laac\TfsGameDriver\TfsAccountIdentityPolicy;
use Laac\TfsGameDriver\TfsAccountImportReader;
use Laac\TfsGameDriver\TfsAccountSchemaProfile;
use Laac\TfsGameDriver\TfsCharacterCreationValidator;
use Laac\TfsGameDriver\TfsCharacterCreator;
use Laac\TfsGameDriver\TfsCharacterRowMapper;
use Laac\TfsGameDriver\TfsGameDriver;
use Laac\TfsGameDriver\TfsStarterEquipment;
use Laac\TfsGameDriver\TfsVocationCatalog;
use Laac\TfsGameDriver\TfsWriteFailureClassifier;
use PDOException;
use Throwable;

/**
 * MySQL world projections for TFS 0.4 rev. 3777.
 *
 * @SuppressWarnings("PHPMD.TooManyMethods") The facade delegates each capability to its adapter.
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") Methods implement separately discoverable read contracts.
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") The facade composes independent driver contracts.
 */
final readonly class LegacyTfsGameDriver extends TfsGameDriver implements
    GameBanSourceInterface,
    GameBridgeProviderInterface,
    GameCharacterBulkReaderInterface,
    GameCharacterCreationDiagnosticsInterface,
    GameCharacterDeliveryReaderInterface,
    GameCharacterLifecycleInterface,
    GameDeathSnapshotReaderInterface,
    GameGuildAuthorityInterface,
    GameGuildCreatorInterface,
    GameGuildLifecycleReaderInterface,
    GameGuildReaderInterface,
    GameGuildRecruitmentEligibilityInterface,
    GameGuildWarReaderInterface,
    GameHouseReaderInterface,
    GameOnlineSnapshotReaderInterface,
    GameVocationCatalogInterface,
    GuildHouseTransferReader,
    HouseOwnershipHistoryReader,
    StandaloneParcelProviderInterface
{
    private TfsCharacterCreator $creator;

    private TfsCharacterCreationValidator $creationValidator;

    private LegacyCharacterDeletion $deletion;

    private LegacyAccountBans $bans;

    private LegacyGuildLifecycleReader $lifecycleReader;

    private int $world;

    private LegacyGuildReader $guilds;

    private LegacyGuildAdmission $admission;

    private LegacyHouseReader $houses;

    private LegacyBulkReader $bulk;

    private LegacyOnlineReader $online;

    private LegacyDeathReader $deaths;

    private NekiroTfsPublicVocationPolicy $vocations;

    public function __construct(Container $container, Repository $config, GameOnlineConfiguration $limits)
    {
        $profile = TfsAccountSchemaProfile::Tfs04;
        parent::__construct($profile->value, $container, new TfsWriteFailureClassifier, new TfsAccountImportReader,
            new TfsAccountIdentityPolicy, $profile);
        $world = filter_var($config->get('game-driver.legacy_world_id'), FILTER_VALIDATE_INT);
        if ($world === false || $world < 0 || $world > 255) {
            throw new InvalidArgumentException('TFS_LEGACY_WORLD_ID must be an integer between 0 and 255.');
        }
        $this->world = $world;
        $this->bans = new LegacyAccountBans($world);
        $settings = $config->get('game-vocations.profiles')[$profile->value] ?? [];
        $catalog = new TfsVocationCatalog($settings['catalog_path'] ?? '');
        $schema = new LegacyCharacterSchema;
        $templates = new LegacyCharacterTemplates($config->get('tfs-character-creation', []), $world);
        $creation = new NekiroTfsCharacterCreationProfile;
        $equipment = new TfsStarterEquipment;
        $storage = new LegacyCharacterCreationStorage($world);
        $this->creator = new TfsCharacterCreator($creation, $templates, $equipment, $storage);
        $this->creationValidator = new TfsCharacterCreationValidator($creation, $templates, $equipment, $storage);
        $this->deletion = new LegacyCharacterDeletion($schema, $config, $world);
        $this->vocations = new NekiroTfsPublicVocationPolicy($catalog, $settings['public_aliases'] ?? []);
        $mapper = new TfsCharacterRowMapper($schema, $this->vocations, $catalog);
        $this->bulk = new LegacyBulkReader($schema, $this->vocations, $mapper, $world);
        $this->online = new LegacyOnlineReader($schema, $this->vocations, $mapper, $limits->maximumCharacters(), $world);
        $this->lifecycleReader = new LegacyGuildLifecycleReader($world, (bool) $config->get('game-driver.legacy_guild_halls', false));
        $this->admission = new LegacyGuildAdmission($world);
        $this->guilds = new LegacyGuildReader($world);
        $this->houses = new LegacyHouseReader($world, (bool) $config->get('game-driver.legacy_guild_halls', false));
        $this->deaths = new LegacyDeathReader($world);
    }

    public function standaloneParcelTransport(): StandaloneParcelTransportInterface
    {
        return new TfsParcelMailbox($this->runtimeConnection());
    }

    public function descriptor(): GameDriverDescriptor
    {
        $base = parent::descriptor();

        return new GameDriverDescriptor($base->key, $base->name, $base->packageName, $base->version,
            $base->apiVersion, $base->profile, [...$base->capabilities, GameDriverCapability::CharacterBulkRead,
                GameDriverCapability::OnlineSnapshotRead, GameDriverCapability::DeathSnapshotRead,
                GameDriverCapability::GuildSnapshotRead, GameDriverCapability::GuildWarSnapshotRead,
                GameDriverCapability::HouseSnapshotRead, GameDriverCapability::GuildCreate,
                GameDriverCapability::StandaloneParcelDelivery, GameDriverCapability::CharacterCreate, GameDriverCapability::CharacterDelete, GameDriverCapability::AccountBanManagement]);
    }

    public function inspectGameSchema(): GameSchemaValidationResultData
    {
        $base = parent::inspectGameSchema();
        $issues = $base->issueCodes;
        $schema = $this->readConnection()->getSchemaBuilder();
        try {
            $this->vocations->ensureIsValid();
        } catch (GameDriverOperationException) {
            $issues[] = 'vocations.file_invalid';
        }
        $columns = [];
        foreach ([
            'players' => [...(new LegacyCharacterSchema)->requiredColumns(), 'online', 'maglevel', 'manaspent', 'rank_id', 'guildnick'],
            'player_skills' => ['player_id', 'skillid', 'value', 'count'],
            'player_deaths' => ['id', 'player_id', 'date', 'level'],
            'guilds' => ['id', 'world_id', 'name', 'ownerid', 'creationdata'],
            'guild_ranks' => ['id', 'guild_id', 'name', 'level'],
            'guild_invites' => ['player_id', 'guild_id'],
            'guild_wars' => ['id', 'guild_id', 'enemy_id', 'begin', 'end', 'status'],
            'guild_kills' => ['id', 'guild_id', 'war_id', 'death_id'],
            'houses' => ['id', 'world_id', 'name', 'town', 'size', 'beds', 'rent', 'owner', 'guild', 'paid', 'warnings'],
            'house_auctions' => ['house_id', 'world_id', 'bid', 'endtime'],
            'killers' => ['id', 'death_id', 'final_hit'],
            'player_killers' => ['kill_id', 'player_id'],
            'environment_killers' => ['kill_id', 'name'],
        ] as $table => $required) {
            $columns[$table] = $schema->getColumnListing($table);
            if (array_diff($required, $columns[$table]) !== []) {
                $issues[] = $table.'.required_columns_missing';
            }
        }

        return new GameSchemaValidationResultData($issues === [], $base->profile,
            hash('sha256', $base->fingerprint.json_encode($columns, JSON_THROW_ON_ERROR)), $issues);
    }

    public function readCharacterBulkBatch(?GameSyncCursorData $cursor, int $limit): GameCharacterBatchData
    {
        return $this->bulk->read($this->readConnection(), $cursor, $limit);
    }

    public function readOnlineSnapshotBatch(?GameSyncCursorData $cursor, int $limit): GameOnlineBatchData
    {
        return $this->online->read($this->readConnection(), $cursor, $limit);
    }

    public function readDeathSnapshot(int $globalLimit, int $perCharacterLimit, int $maximumRows): iterable
    {
        return $this->deaths->read($this->readConnection(), $globalLimit, $perCharacterLimit, $maximumRows);
    }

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

    public function writeAccountBan(GameBanIdentity $identity, ?GameBanRecord $before, ?GameBanRecord $after): void
    {
        $this->banCall(fn () => $this->bans->write($this->runtimeConnection(), $identity, $before, $after));
    }

    public function readBanIdentity(string $accountId): ?GameBanIdentity
    {
        try {
            $row = $this->readConnection()->table('accounts')->where('id', $accountId)
                ->where('group_id', 1)->where('id', '<>', 1)->first(['id', 'name', 'email']);
        } catch (Throwable $exception) {
            throw new GameBanSourceFailureException('The source account identity is unavailable.', previous: $exception);
        }

        return $row === null ? null : new GameBanIdentity((string) $row->id, $row->name, $row->email);
    }

    public function characterTemplates(): array
    {
        return $this->creator->choices();
    }

    /** @SuppressWarnings("PHPMD.BooleanArgumentFlag") Database access requires an explicit diagnostic probe. */
    public function characterCreationDiagnostic(bool $checkDatabase = false): CharacterCreationDiagnosticData
    {
        return $this->creationValidator->inspect($checkDatabase ? $this->runtimeConnection() : null);
    }

    public function createCharacter(string $accountId, string $accountName, string $email,
        string $name, int $sex, string $template, int $maximum): string
    {
        return $this->creator->create($this->runtimeConnection(), $accountId, $accountName, $email,
            $name, $sex, $template, $maximum);
    }

    public function readAccountCharacters(string $accountId): array
    {
        return $this->bulk->readAccount($this->readConnection(), $accountId);
    }

    public function deletionFingerprint(CharacterDeletionTarget $target): string
    {
        return $this->deletion->fingerprint($this->runtimeConnection(), $target);
    }

    public function changeCharacterDeletion(CharacterDeletionTarget $target, CharacterDeletionAction $action): void
    {
        $this->deletion->change($this->runtimeConnection(), $target, $action);
    }

    public function readCharacterDelivery(string $accountId, string $characterId): ?GameCharacterDeliveryData
    {
        $player = $this->readConnection()->table('players as p')->join('accounts as a', 'a.id', '=', 'p.account_id')
            ->where('p.world_id', $this->world)->where('p.deleted', 0)->where('p.id', $characterId)
            ->where('p.account_id', $accountId)->where('p.group_id', 1)->where('a.group_id', 1)
            ->where('a.id', '<>', 1)->first(['p.town_id', 'p.level']);

        return $player === null ? null : new GameCharacterDeliveryData((int) $player->town_id, null, (int) $player->level);
    }

    public function guildRole(string $guildId, array $accountIds, int $createdAt): string
    {
        $roles = $this->guildCharacterRoles($guildId, $accountIds, $createdAt);
        foreach (['leader', 'vice_leader', 'member'] as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        return 'outsider';
    }

    public function guildCharacterRoles(string $guildId, array $accountIds, int $createdAt): array
    {
        return $this->admission->roles($this->readConnection(), $guildId, $accountIds, $createdAt);
    }

    public function assertGuildCreationEligible(GuildCreationData $request): void
    {
        $this->admission->assertFounder($this->readConnection(), $request);
    }

    public function createGuild(GuildCreationData $request): string
    {
        return $this->admission->create($this->runtimeConnection(), $request);
    }

    public function assertGuildRecruitmentEligible(GuildRecruitmentRequirementsData $requirements): void
    {
        $this->admission->assertCandidate($this->readConnection(), $requirements);
    }

    public function readGuildLifecycle(string $guildId, int $createdAt, int $maximum): ?GuildLifecycleSnapshotData
    {
        return $this->lifecycleReader->read($this->readConnection(), $guildId, $createdAt, $maximum);
    }

    public function readGuildJoinTime(string $commandId, string $payloadHash): ?int
    {
        return $this->lifecycleReader->joinTime($this->readConnection(), $commandId, $payloadHash);
    }

    public function readGuilds(int $maximumRows): GameGuildSnapshotData
    {
        return $this->guilds->read($this->readConnection(), 'guilds', $maximumRows);
    }

    public function readGuildWars(int $maximumRows): GameGuildSnapshotData
    {
        return $this->guilds->read($this->readConnection(), 'guild_wars', $maximumRows);
    }

    public function readHouseOwnershipHistory(string $houseId): array
    {
        return $this->houses->history($this->readConnection(), $houseId);
    }

    public function readTransferredGuildHouses(string $commandId, int $maximumRows): HouseSnapshotData
    {
        return $this->houses->read($this->readConnection(), $maximumRows, $commandId);
    }

    public function readHouses(int $maximumRows): HouseSnapshotData
    {
        return $this->houses->read($this->readConnection(), $maximumRows);
    }

    public function vocationCatalog(): array
    {
        return $this->vocations->vocationCatalog();
    }

    /** @throws GameBridgeException If runtime credentials are unavailable. */
    public function bridgeTransport(): GameBridgeTransportInterface
    {
        try {
            return new DatabaseBridgeTransport($this->runtimeConnection());
        } catch (Throwable $exception) {
            throw new GameBridgeException('Game bridge runtime connection is unavailable.', previous: $exception);
        }
    }

    private function banCall(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (PDOException|QueryException $exception) {
            throw new GameBanSourceFailureException(
                'The game ban source result could not be confirmed.', previous: $exception);
        }
    }
}
