<?php

declare(strict_types=1);

namespace App\Console\Commands\GameAccount;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\ImportExistingGameAccounts;
use Illuminate\Console\Command;
use Throwable;

final class ImportGameAccountsCommand extends Command
{
    protected $signature = 'game:accounts:import {--dry-run : Classify engine accounts without changing application state}';

    protected $description = 'Import pre-existing engine accounts for operator-reviewed reconstruction.';

    /**
     * Report conflicts without failing the run.
     *
     * This intentionally differs from reconciliation, which fails when anything requires attention.
     * Conflicts are a normal steady state on a legacy server, and a scheduled command that always exits
     * non-zero teaches operators to ignore it.
     */
    public function handle(ImportExistingGameAccounts $import): int
    {
        try {
            $result = $import->import((bool) $this->option('dry-run'));
        } catch (GameAccountOperationException $exception) {
            $this->components->error($exception->getMessage());
            $this->line('Failure category: '.$exception->failureCategory->value);

            return self::FAILURE;
        } catch (Throwable $exception) {
            // A raw driver or database exception carries the host, database name, and query, so the
            // console gets a bounded summary and the full detail goes to the application log.
            report($exception);
            $this->components->error('The game-account import failed unexpectedly.');
            $this->line('Exception class: '.$exception::class);
            $this->line('See the application log for details.');

            return self::FAILURE;
        }

        $this->table(['Property', 'Value'], [
            ['Mode', $result->dryRun ? 'dry-run' : 'write'],
            ['Accounts read', (string) $result->read],
            ['Newly imported', (string) $result->created],
            ['Refreshed', (string) $result->refreshed],
            ['Ready for delivery', (string) $result->ready],
            ['Conflicts', (string) $result->conflicts],
            ['No contact address', (string) $result->noContact],
            ['Excluded as privileged', (string) $result->excluded],
            ['Skipped, already a LAAC user', (string) $result->skippedExistingUser],
            ['Skipped, already linked', (string) $result->skippedAlreadyLinked],
            ['Skipped, link already sent', (string) $result->skippedLinkSent],
            ['Skipped, completed or revoked', (string) $result->skippedTerminal],
            ['Requires attention', (string) $result->requiresAttention()],
            ['Duration', $result->durationMs.' ms'],
        ]);

        return self::SUCCESS;
    }
}
