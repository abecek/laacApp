<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameBridge\Contracts\GameBridgeMetricsInterface;
use App\Application\GameBridge\Contracts\GameBridgeTransportInterface;
use App\Application\GameBridge\Data\GameBridgeCommandData;
use App\Domain\GameBridge\GameBridgeException;

final class FakeGameBridgeTransport implements GameBridgeMetricsInterface, GameBridgeTransportInterface
{
    /** @var array<string, mixed>|null */
    public ?array $metricsData = null;

    public int $metricsReads = 0;

    public bool $metricsUnavailable = false;

    /** @var array<string, GameBridgeCommandData> */
    public array $commands = [];

    /** @var array<string, string> */
    public array $states = [];

    /** @var array<string, array<array-key, mixed>> */
    public array $resultData = [];

    /** @var array<string, string> */
    public array $resultCodes = [];

    public bool $lostResponse = false;

    public bool $stale = false;

    public int $sends = 0;

    public string $profile = 'test';

    /** @var list<string> */
    public array $unsupportedOperations = [];

    /** @var list<string> */
    public array $additionalOperations = [];

    /**
     * @return array<string, mixed>|null
     *
     * @throws GameBridgeException If the test simulates a source telemetry outage.
     */
    public function metrics(string $server, string $profile): ?array
    {
        $this->metricsReads++;
        if ($this->metricsUnavailable) {
            throw new GameBridgeException('Injected telemetry outage.');
        }

        return $this->metricsData;
    }

    /** @throws GameBridgeException If the test simulates a lost delivery response after recording the command. */
    public function send(GameBridgeCommandData $command): void
    {
        $this->sends++;
        $this->commands[$command->id] = $command;
        if ($this->lostResponse) {
            throw new GameBridgeException('Injected lost delivery response.');
        }
    }

    /**
     * @return array{state: string, code: string|null, hash: string, server: string, profile: string,
     *     operation: string, protocol: int, expiresAt: int, data: array<array-key, mixed>}|null
     */
    public function result(string $id): ?array
    {
        $command = $this->commands[$id] ?? null;
        if ($command === null) {
            return null;
        }
        $state = $this->states[$id] ?? 'queued';

        return ['state' => $state, 'code' => $this->resultCodes[$id] ?? match ($state) {
            'applied' => match ($command->operation) {
                'bridge.ping.v1' => 'pong', 'guild.join.v1', 'guild.join.v2' => 'joined',
                'guild.rank.change.v1', 'guild.rank.change.v2' => 'rank_changed', default => 'member_removed',
            },
            'rejected' => 'character_online', default => null,
        }, 'hash' => $command->hash, 'server' => $command->server, 'profile' => $command->profile,
            'operation' => $command->operation, 'protocol' => 1, 'expiresAt' => $command->expiresAt,
            'data' => $this->resultData[$id] ?? []];
    }

    /** @return array{profile: string, protocol: int, capabilities: list<string>, checkedAt: int} */
    public function status(string $server): array
    {
        $capabilities = ['guild.join.v1', 'bridge.ping.v1', 'guild.refresh.v1', 'guild.activity.v1',
            'account.ban.impose.v1', 'account.ban.shorten.v1', 'account.ban.lift.v1', 'character.kick.v1',
            'guild.leave.v1', 'guild.kick.v1', 'guild.rank.change.v1', 'guild.leadership.v1',
            'guild.dissolve.v1', 'guild.lifecycle.admin.v1', 'guild.join.v2', 'guild.leave.v2', 'guild.kick.v2',
            'guild.rank.change.v2', 'guild.leadership.v2', 'guild.dissolve.v2', 'guild.lifecycle.admin.v2'];

        return ['profile' => $this->profile, 'protocol' => 1,
            'capabilities' => array_values(array_diff([...$capabilities, ...$this->additionalOperations],
                $this->unsupportedOperations)),
            'checkedAt' => time() - ($this->stale ? 1000 : 0)];
    }
}
