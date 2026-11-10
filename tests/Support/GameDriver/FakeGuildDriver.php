<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameBridge\Contracts\GameBridgeProviderInterface;
use App\Application\GameBridge\Contracts\GameBridgeTransportInterface;
use App\Application\GameGuild\Contracts\GameGuildAuthorityInterface;
use App\Application\GameGuild\Contracts\GameGuildCreatorInterface;
use App\Application\GameGuild\Contracts\GameGuildReaderInterface;
use App\Application\GameGuild\Contracts\GameGuildWarReaderInterface;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\Data\GuildCreationData;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameGuild\GuildActionRejectedException;
use RuntimeException;

final class FakeGuildDriver implements
    GameBridgeProviderInterface,
    GameDriverInterface,
    GameGuildAuthorityInterface,
    GameGuildCreatorInterface,
    GameGuildReaderInterface,
    GameGuildWarReaderInterface
{
    public GameGuildSnapshotData $guilds;

    public GameGuildSnapshotData $wars;

    public bool $fail = false;

    public ?GameBridgeTransportInterface $bridge = null;

    public string $role = 'leader';

    /** @var array<array-key, string>|null */
    public ?array $characterRoles = null;

    public int $writes = 0;

    public ?string $rejection = null;

    public bool $loseWriteResponse = false;

    public function __construct()
    {
        $this->guilds = new GameGuildSnapshotData([
            'guilds' => [], 'ranks' => [], 'memberships' => [], 'invites' => [],
        ]);
        $this->wars = new GameGuildSnapshotData(['wars' => [], 'kills' => []]);
    }

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor('guild-test', 'Guild test driver', 'built-in', '1.0.0',
            GameDriverApiVersion::CURRENT, 'test', [GameDriverCapability::GuildSnapshotRead,
                GameDriverCapability::GuildWarSnapshotRead, GameDriverCapability::GuildCreate]);
    }

    /** @throws RuntimeException If a source failure or row-limit overflow is injected. */
    public function readGuilds(int $maximumRows): GameGuildSnapshotData
    {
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

    public function guildRole(string $guildId, array $accountIds, int $createdAt): string
    {
        return $guildId !== '' && $accountIds !== [] && $createdAt >= 0 ? $this->role : 'outsider';
    }

    public function guildCharacterRoles(string $guildId, array $accountIds, int $createdAt): array
    {
        return $this->guildRole($guildId, $accountIds, $createdAt) === 'outsider'
            ? [] : ($this->characterRoles ?? ['42' => $this->role]);
    }

    /** @throws GameBridgeException If the test did not configure a bridge transport. */
    public function bridgeTransport(): GameBridgeTransportInterface
    {
        return $this->bridge ?? throw new GameBridgeException('No test bridge.');
    }
}
