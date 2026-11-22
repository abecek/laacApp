<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameBridge\Contracts\GameBridgeProviderInterface;
use App\Application\GameBridge\Contracts\GameBridgeTransportInterface;
use App\Application\GameGuild\Contracts\GameGuildLifecycleReaderInterface;
use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Application\GameHouse\Contracts\GameHouseReaderInterface;
use App\Application\GameHouse\Data\HouseSnapshotData;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use RuntimeException;

final class FakeHouseDriver implements
    GameBridgeProviderInterface,
    GameDriverInterface,
    GameGuildLifecycleReaderInterface,
    GameHouseReaderInterface
{
    public ?FakeGameBridgeTransport $bridge = null;

    public HouseSnapshotData $snapshot;

    public bool $fail = false;

    public ?GuildLifecycleSnapshotData $guildLifecycle = null;

    public function bridgeTransport(): GameBridgeTransportInterface
    {
        return $this->bridge ??= new FakeGameBridgeTransport;
    }

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor(
            key: 'house-test', name: 'House test', packageName: 'tests/house-driver', version: '1.0.0',
            apiVersion: GameDriverApiVersion::CURRENT, profile: 'test',
            capabilities: [GameDriverCapability::HouseSnapshotRead],
        );
    }

    /** @throws RuntimeException If the test simulates a disconnected source. */
    public function readHouses(int $maximumRows): HouseSnapshotData
    {
        if ($this->fail || count($this->snapshot->houses) > $maximumRows) {
            throw new RuntimeException('Test source unavailable or excessive.');
        }

        return $this->snapshot;
    }

    public function readGuildLifecycle(string $guildId, int $createdAt, int $maximum): ?GuildLifecycleSnapshotData
    {
        return $this->guildLifecycle;
    }

    public function readGuildJoinTime(string $commandId, string $payloadHash): ?int
    {
        return null;
    }
}
