<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameBridge\Contracts\GameBridgeProviderInterface;
use App\Application\GameBridge\Contracts\GameBridgeTransportInterface;
use App\Application\GameDriver\Contracts\GameDriverSchemaInspectorInterface;
use App\Application\GameDriver\Data\GameSchemaValidationResultData;
use App\Domain\GameBan\Contracts\GameBanSourceInterface;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanHistoryRecord;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use Closure;
use RuntimeException;

final class FakeGameBanDriver implements
    GameBanSourceInterface,
    GameBridgeProviderInterface,
    GameDriverInterface,
    GameDriverSchemaInspectorInterface
{
    public ?GameBridgeTransportInterface $bridge = null;

    /** @var list<GameBanHistoryRecord> */
    public array $history = [];

    /** @var array<int|string, GameBanRecord> */
    public array $bans = [];

    public ?GameBanIdentity $identity = null;

    public bool $reject = false;

    public bool $loseConfirmation = false;

    public bool $unavailable = false;

    public int $writes = 0;

    public ?Closure $afterWrite = null;

    /** @throws GameBridgeException If no test transport was supplied. */
    public function bridgeTransport(): GameBridgeTransportInterface
    {
        return $this->bridge ?? throw new GameBridgeException('No test bridge installed.');
    }

    public function readAccountBanHistory(int $limit): array
    {
        return array_slice($this->history, 0, $limit + 1);
    }

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor('fake-bans', 'Fake', 'built-in', '1', 1, 'fake-v1', [
            GameDriverCapability::AccountBanManagement,
        ]);
    }

    public function inspectGameSchema(): GameSchemaValidationResultData
    {
        return new GameSchemaValidationResultData(true, 'fake-v1', hash('sha256', 'fake-v1'));
    }

    public function readAccountBans(int $timestamp, int $limit): array
    {
        if ($this->unavailable) {
            throw new RuntimeException('Sensitive connection details must not escape.');
        }

        return array_slice(array_values(array_filter($this->bans,
            fn (GameBanRecord $ban): bool => $ban->isActiveAt($timestamp))), 0, $limit + 1);
    }

    public function readAccountBan(string $accountId): ?GameBanRecord
    {
        return $this->bans[$accountId] ?? null;
    }

    public function readBanIdentity(string $accountId): ?GameBanIdentity
    {
        return $this->identity?->accountId === $accountId ? $this->identity : null;
    }

    public function writeAccountBan(GameBanIdentity $identity, ?GameBanRecord $before, ?GameBanRecord $after): void
    {
        if ($this->reject || $identity->fingerprint() !== $this->identity?->fingerprint()
            || $this->readAccountBan($identity->accountId)?->fingerprint() !== $before?->fingerprint()) {
            throw new GameBanConflictException('Rejected by the engine.');
        }
        $this->writes++;
        unset($this->bans[$identity->accountId]);
        if ($after !== null) {
            $this->bans[$identity->accountId] = $after;
        }
        if ($this->afterWrite !== null) {
            ($this->afterWrite)();
        }
        if ($this->loseConfirmation) {
            throw new RuntimeException('Connection lost during commit.');
        }
    }
}
