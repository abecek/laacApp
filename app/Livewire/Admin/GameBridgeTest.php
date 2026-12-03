<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Application\GameBridge\TestGameBridge;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\ItemShop\TestItemShopBridge;
use App\Domain\GameBridge\GameBridgeException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class GameBridgeTest extends Component
{
    #[Locked]
    public bool $forItemShop = false;

    #[Locked]
    public ?string $operationId = null;

    #[Locked]
    public string $state = 'idle';

    #[Locked]
    public string $description = '';

    /**
     * Explicitly initiate the diagnostic; rendering never sends or reads source commands.
     *
     * @throws AuthorizationException If diagnostic permissions were revoked or the call was forged.
     * @throws QueryException If the durable local diagnostic intent cannot be persisted.
     * @throws ModelNotFoundException If the diagnostic disappears during reconciliation.
     * @throws Throwable If an intent or diagnostic model-event listener fails.
     */
    public function start(): void
    {
        try {
            $this->operationId = $this->diagnostic()->start();
            $this->refreshResult();
        } catch (GameBridgeException|GameDriverOperationException $exception) {
            report($exception);
            $this->operationId = null;
            $this->state = 'error';
            $this->description = $this->forItemShop
                ? 'Cannot start the Item Shop connection test. Check the TFS heartbeat, bridge and ping handler.'
                : 'Cannot start the bridge test. Enable the bridge and install/reload '
                    .'the ping SQL/Lua handler. Check the heartbeat and application logs.';
        }
    }

    /**
     * Update only the explicitly started diagnostic; stop automatic polling after success or timeout.
     *
     * @throws AuthorizationException If diagnostic permissions were revoked or the call was forged.
     * @throws ModelNotFoundException If the selected diagnostic no longer exists in the current source scope.
     * @throws QueryException If the diagnostic journal cannot be read or updated.
     * @throws Throwable If a reconciliation diagnostic model-event listener fails.
     */
    public function refreshResult(): void
    {
        if ($this->operationId === null) {
            return;
        }
        $result = $this->diagnostic()->result($this->operationId);
        $this->state = $result['state'];
        $this->description = $result['description'];
    }

    /** Render local state only; status-page visits must not probe the source database. */
    public function render(): View
    {
        return view('livewire.admin.game-bridge-test');
    }

    private function diagnostic(): TestGameBridge|TestItemShopBridge
    {
        return $this->forItemShop ? app(TestItemShopBridge::class) : app(TestGameBridge::class);
    }
}
