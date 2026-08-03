<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDatabase;

use App\Application\GameDatabase\TestGameDatabaseConnection;
use Illuminate\Console\Command;

final class TestGameDatabaseConnectionCommand extends Command
{
    protected $signature = 'game-db:connection-test';

    protected $description = 'Test authentication and SELECT access through the configured game database transport.';

    /**
     * Render only the categorized result so connection strings and driver exceptions never reach the terminal.
     */
    public function handle(TestGameDatabaseConnection $test): int
    {
        $result = $test->test();

        if ($result->failed()) {
            $this->components->error($result->message);

            return self::FAILURE;
        }

        $this->components->info($result->message);
        $this->line("Duration: {$result->durationMilliseconds} ms");

        return self::SUCCESS;
    }
}
