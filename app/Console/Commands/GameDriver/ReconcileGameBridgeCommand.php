<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Throwable;

final class ReconcileGameBridgeCommand extends Command
{
    protected $signature = 'game:bridge:reconcile';

    protected $description = 'Deliver durable game commands and reconcile acknowledgements without replaying mutations';

    /**
     * @throws QueryException If reading operations or persisting retry diagnostics fails.
     * @throws ModelNotFoundException If an operation disappears before its diagnostic can be recorded.
     * @throws Throwable If a diagnostic model-event listener propagates a failure.
     */
    public function handle(ReconcileGameBridgeOperation $reconcile, GameDriverConfiguration $configuration): int
    {
        if (! filter_var(config('game-bridge.enabled'), FILTER_VALIDATE_BOOL)) {
            $this->components->info('Game bridge is disabled.');

            return self::SUCCESS;
        }
        $operations = GameBridgeOperation::query()->where(['server_key' => $configuration->serverKey(),
            'driver_key' => $configuration->activeDriverKey(), 'driver_profile' => $configuration->profile()])
            ->whereNull('finalized_at')
            ->orderBy('checked_at')->orderBy('created_at')->limit(100)->get();
        foreach ($operations as $operation) {
            $reconcile->run($operation);
        }
        $this->components->info('Reconciled game commands: '.$operations->count());

        return self::SUCCESS;
    }
}
