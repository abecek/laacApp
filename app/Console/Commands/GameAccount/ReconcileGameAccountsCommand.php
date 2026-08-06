<?php

declare(strict_types=1);

namespace App\Console\Commands\GameAccount;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\ReconcileGameAccountLinks;
use Illuminate\Console\Command;

final class ReconcileGameAccountsCommand extends Command
{
    protected $signature = 'game:accounts:reconcile {--dry-run : Inspect links without changing application state}';

    protected $description = 'Reconcile only LAAC users already linked or pending linkage to game accounts.';

    public function handle(ReconcileGameAccountLinks $reconciler): int
    {
        try {
            $result = $reconciler->reconcile((bool) $this->option('dry-run'));
        } catch (GameAccountOperationException $exception) {
            $this->components->error($exception->getMessage());
            $this->line('Failure category: '.$exception->failureCategory->value);

            return self::FAILURE;
        }

        $this->table(['Property', 'Value'], [
            ['Mode', $result->dryRun ? 'dry-run' : 'write'],
            ['Checked', (string) $result->checked],
            ['Reconciled', (string) $result->reconciled],
            ['Requires attention', (string) $result->requiresAttention],
            ['Missing externally', (string) $result->missing],
            ['Duration', $result->durationMs.' ms'],
        ]);

        return $result->requiresAttention === 0 ? self::SUCCESS : self::FAILURE;
    }
}
