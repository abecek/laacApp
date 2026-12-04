<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\Lifecycle\ProcessGuildLifecycle;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Throwable;

final class ProcessGuildLifecycleCommand extends Command
{
    protected $signature = 'game:guilds:process-lifecycle';

    protected $description = 'Discover leader succession and process due guild dissolution through the bridge';

    /**
     * @throws QueryException If scanning/diagnostic persistence fails.
     * @throws Throwable If an error-reporting extension fails.
     */
    public function handle(ProcessGuildLifecycle $processor, GuildConfiguration $configuration): int
    {
        if (! $configuration->enabled('lifecycle_enabled')) {
            $this->components->warn('Guild lifecycle processing is disabled.');

            return self::SUCCESS;
        }
        $processor->run();
        $this->components->info('Guild lifecycle scan completed; inspect Guild Operations for pending results.');

        return self::SUCCESS;
    }
}
