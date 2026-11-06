<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameDriver\ManageDemoOnlineCharacters;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

// TODO(production): Remove this local-only command before a production release.
final class DemoOnlineCharactersCommand extends Command
{
    protected $signature = 'game:demo:online
        {--count=125 : Number of synthetic online characters, between 1 and 1000}
        {--clear : Remove demo characters and their snapshot instead of generating data}';

    protected $description = 'LOCAL ONLY: create or remove temporary online pagination fixtures in the app database.';

    /** Keep all fixture writes and environment checks in the application action. */
    public function handle(ManageDemoOnlineCharacters $fixtures): int
    {
        try {
            if ($this->option('clear')) {
                $fixtures->clear();
                $this->components->info('Demo online characters removed; real character rows were preserved.');
                $this->line('Restore the real online view with: bin/artisan game:sync:online');

                return self::SUCCESS;
            }

            $count = filter_var($this->option('count'), FILTER_VALIDATE_INT);
            if (! is_int($count)) {
                throw new InvalidArgumentException('Count must be between 1 and 1000.');
            }

            $fixtures->generate($count);
            $this->components->info("Created {$count} demo online characters. Open /characters/online.");
            $this->components->warn('The demo snapshot replaces the online view, not real game data.');
            $this->line('Pause character/online schedules during testing. Rerun this command to refresh the snapshot.');
            $this->line('Cleanup: bin/artisan game:demo:online --clear');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
