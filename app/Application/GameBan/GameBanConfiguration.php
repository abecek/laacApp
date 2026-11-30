<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Application\GameDriver\GameDriverConfiguration;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class GameBanConfiguration
{
    public function __construct(
        private Repository $config,
        private GameDriverConfiguration $driver
    ) {}

    /** @return array{server_key: string, driver_key: string, driver_profile: string} */
    public function scope(): array
    {
        return [
            'server_key' => $this->driver->serverKey(),
            'driver_key' => $this->driver->activeDriverKey(),
            'driver_profile' => $this->driver->profile(),
        ];
    }

    public function syncEnabled(): bool
    {
        return $this->config->get('game-account-bans.sync_enabled') === true;
    }

    /** @throws InvalidArgumentException If selecting an unknown writer could silently bypass bridge enforcement. */
    public function bridgeWrites(): bool
    {
        $mode = $this->config->get('game-account-bans.write_mode', 'bridge');
        if (! in_array($mode, ['direct', 'bridge'], true)) {
            throw new InvalidArgumentException('Game ban write mode must be direct or bridge.');
        }

        return $mode === 'bridge';
    }

    public function writesEnabled(): bool
    {
        return $this->syncEnabled() && $this->config->get('game-account-bans.access_mode') === 'read_write'
            && $this->moderatorId() !== null;
    }

    public function moderatorId(): ?string
    {
        $value = $this->config->get('game-account-bans.moderator_character_id');

        return (is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) === 1
            ? (string) $value : null;
    }

    public function publicBadge(): bool
    {
        return $this->config->get('game-account-bans.public_badge') === true;
    }

    public function maximumRows(): int
    {
        return max(1, min(100_000, (int) $this->config->get('game-account-bans.maximum_rows', 10_000)));
    }

    public function historyMaximumRows(): int
    {
        return max(1, min(100_000, (int) $this->config->get('game-account-bans.history_maximum_rows', 10_000)));
    }

    public function staleAfterSeconds(): int
    {
        return max(60, (int) $this->config->get('game-account-bans.stale_after_seconds', 900));
    }
}
