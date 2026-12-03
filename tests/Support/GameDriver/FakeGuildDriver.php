<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameBridge\Contracts\GameBridgeProviderInterface;
use App\Application\GameBridge\Contracts\GameBridgeTransportInterface;
use App\Application\GameDriver\Contracts\GameCharacterDeliveryReaderInterface;
use App\Application\GameDriver\Data\GameCharacterDeliveryData;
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
use App\Application\GameHouse\Contracts\GuildHouseTransferReader;
use App\Application\GameHouse\Data\HouseSnapshotData;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameGuild\GuildActionRejectedException;
use Closure;
use PDOException;
use RuntimeException;
use Throwable;

final class FakeGuildDriver implements
    GameBridgeProviderInterface,
    GameCharacterDeliveryReaderInterface,
    GameDriverInterface,
    GameGuildAuthorityInterface,
    GameGuildCreatorInterface,
    GameGuildLifecycleReaderInterface,
    GameGuildReaderInterface,
    GameGuildRecruitmentEligibilityInterface,
    GameGuildWarReaderInterface,
    GuildHouseTransferReader
{
    /** @var array<array-key, array<array-key, GameCharacterDeliveryData>> */
    public array $characterDelivery = [];

    public GameGuildSnapshotData $guilds;

    public GameGuildSnapshotData $wars;

    public bool $fail = false;

    public bool $failAuthority = false;

    public ?GuildLifecycleSnapshotData $lifecycle = null;

    public ?HouseSnapshotData $transferredHouses = null;

    public ?string $lastHouseTransferId = null;

    public ?int $joinTime = null;

    /** @var (Closure(): void)|null */
    public ?Closure $beforeGuildRead = null;

    public ?GameBridgeTransportInterface $bridge = null;

    public string $role = 'leader';

    /** @var array<array-key, string>|null */
    public ?array $characterRoles = null;

    /** @var array<array-key, array<array-key, string>> */
    public array $characterRolesByGuild = [];

    public int $writes = 0;

    public ?string $rejection = null;

    public ?string $recruitmentRejection = null;

    public bool $recruitmentUnavailable = false;

    public ?GuildRecruitmentRequirementsData $lastRecruitmentRequirements = null;

    public bool $loseWriteResponse = false;

    public function __construct()
    {
        $this->guilds = new GameGuildSnapshotData([
            'guilds' => [], 'ranks' => [], 'memberships' => [], 'invites' => [],
        ]);
        $this->wars = new GameGuildSnapshotData(['wars' => [], 'kills' => []]);
    }

    public function readCharacterDelivery(string $accountId, string $characterId): ?GameCharacterDeliveryData
    {
        return $this->characterDelivery[$accountId][$characterId] ?? null;
    }

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor('guild-test', 'Guild test driver', 'built-in', '1.0.0',
            GameDriverApiVersion::CURRENT, 'test', [GameDriverCapability::GuildSnapshotRead,
                GameDriverCapability::GuildWarSnapshotRead, GameDriverCapability::GuildCreate]);
    }

    /** @throws RuntimeException If a source snapshot failure is injected. */
    public function readGuildLifecycle(string $guildId, int $createdAt, int $maximum): ?GuildLifecycleSnapshotData
    {
        if ($this->fail) {
            throw new RuntimeException('Injected source snapshot failure.');
        }

        return $this->lifecycle;
    }

    public function readGuildJoinTime(string $commandId, string $payloadHash): ?int
    {
        return $this->joinTime;
    }

    /** Record the scope of the targeted request so tests can check it against the receipt. */
    public function readTransferredGuildHouses(string $commandId, int $maximumRows): HouseSnapshotData
    {
        $this->lastHouseTransferId = $commandId;

        return $this->transferredHouses ?? new HouseSnapshotData([]);
    }

    /**
     * @throws GuildActionRejectedException If a current source recruitment rejection is injected.
     * @throws PDOException If an unavailable source is simulated.
     */
    public function assertGuildRecruitmentEligible(GuildRecruitmentRequirementsData $requirements): void
    {
        $this->lastRecruitmentRequirements = $requirements;
        if ($this->recruitmentUnavailable) {
            throw new PDOException('Injected unavailable recruitment source.');
        }
        if ($this->recruitmentRejection !== null) {
            throw new GuildActionRejectedException($this->recruitmentRejection);
        }
    }

    /**
     * @throws RuntimeException If a source failure or row-limit overflow is injected.
     * @throws Throwable If the injected pre-read callback fails.
     */
    public function readGuilds(int $maximumRows): GameGuildSnapshotData
    {
        if ($this->beforeGuildRead !== null) {
            ($this->beforeGuildRead)();
        }
        if ($this->fail || count($this->guilds->datasets['guilds']) > $maximumRows) {
            throw new RuntimeException('Injected source failure.');
        }

        return $this->guilds;
    }

    /** @throws RuntimeException If a source failure or row-limit overflow is injected. */
    public function readGuildWars(int $maximumRows): GameGuildSnapshotData
    {
        if ($this->fail || count($this->wars->datasets['wars']) > $maximumRows) {
            throw new RuntimeException('Injected source failure.');
        }

        return $this->wars;
    }

    /**
     * @throws GuildActionRejectedException If the test injects a source business rejection.
     * @throws RuntimeException If the test simulates a lost response after the source committed.
     */
    public function createGuild(GuildCreationData $request): string
    {
        if ($this->rejection !== null) {
            throw new GuildActionRejectedException($this->rejection);
        }
        $this->writes++;
        $this->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '10', 'name' => $request->name,
            'leader_id' => $request->characterId, 'creationdata' => $request->createdAt]],
            'ranks' => [], 'memberships' => [], 'invites' => []]);
        if ($this->loseWriteResponse) {
            throw new RuntimeException('Injected lost response after game commit.');
        }

        return '10';
    }

    /**
     * @throws GuildActionRejectedException If the test injects a source requirement rejection.
     * @throws PDOException If the test simulates an unavailable source.
     */
    public function assertGuildCreationEligible(GuildCreationData $request): void
    {
        if ($this->fail) {
            throw new PDOException('Injected unavailable source.');
        }
        if ($this->rejection !== null) {
            throw new GuildActionRejectedException($this->rejection);
        }
    }

    public function guildRole(string $guildId, array $accountIds, int $createdAt): string
    {
        return $guildId !== '' && $accountIds !== [] && $createdAt >= 0 ? $this->role : 'outsider';
    }

    /** @throws PDOException If the test simulates an unavailable source authority query. */
    public function guildCharacterRoles(string $guildId, array $accountIds, int $createdAt): array
    {
        if ($this->failAuthority) {
            throw new PDOException('Injected unavailable source authority.');
        }

        return $this->guildRole($guildId, $accountIds, $createdAt) === 'outsider'
            ? [] : ($this->characterRolesByGuild[$guildId] ?? $this->characterRoles ?? ['42' => $this->role]);
    }

    /** @throws GameBridgeException If the test did not configure a bridge transport. */
    public function bridgeTransport(): GameBridgeTransportInterface
    {
        return $this->bridge ?? throw new GameBridgeException('No test bridge.');
    }
}
