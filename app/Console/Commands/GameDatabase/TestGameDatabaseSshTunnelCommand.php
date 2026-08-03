<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDatabase;

use App\Application\GameDatabase\TestGameDatabaseSshTunnel;
use Illuminate\Console\Command;

final class TestGameDatabaseSshTunnelCommand extends Command
{
    protected $signature = 'game-db:ssh-test';

    protected $description = 'Test the configured persistent SSH forward without exposing SSH credentials to PHP.';

    /**
     * Render a safe tunnel result and return a non-zero code only for an actual failure.
     */
    public function handle(TestGameDatabaseSshTunnel $test): int
    {
        $result = $test->test();

        if ($result->failed()) {
            $this->components->error($result->message);

            return self::FAILURE;
        }

        $this->components->info($result->message);

        if ($result->durationMilliseconds !== null) {
            $this->line("Duration: {$result->durationMilliseconds} ms");
        }

        return self::SUCCESS;
    }
}
