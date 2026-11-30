<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameBridge\GameBridgeException;

final class SettingsBridgeStatus
{
    /** @var list<string>|null|false */
    private array|null|false $capabilities = false;

    public function __construct(private readonly GameBridgeConnection $bridge) {}

    /** Report the configured transport, its heartbeat and the exact capabilities advertised by TFS. */
    public function issue(string $operation): ?string
    {
        if (! config('game-bridge.enabled')) {
            return __('Enable the game bridge in deployment configuration.');
        }
        if ($this->capabilities === false) {
            try {
                $this->capabilities = $this->bridge->capabilities();
            } catch (GameBridgeException|GameDriverOperationException) {
                $this->capabilities = null;
            }
        }
        if ($this->capabilities === null) {
            return __('The game bridge status could not be confirmed.');
        }

        return in_array($operation, $this->capabilities, true)
            ? null : __('The game bridge does not advertise :operation.', ['operation' => $operation]);
    }
}
