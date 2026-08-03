<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDatabase;

use App\Application\GameDatabase\GameDatabaseConnectionConfiguration;
use App\Application\GameDatabase\TestGameDatabaseConnection;
use App\Application\GameDatabase\TestGameDatabaseSshTunnel;
use App\Domain\GameDatabase\GameDatabaseTransport;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class ShowGameDatabaseStatusCommand extends Command
{
    protected $signature = 'game-db:status';

    protected $description = 'Show safe transport, SSH-forward, and game database connection diagnostics.';

    /**
     * Run the relevant probes in order so operators can identify the failing connection layer.
     */
    public function handle(
        GameDatabaseConnectionConfiguration $configuration,
        TestGameDatabaseSshTunnel $tunnelTest,
        TestGameDatabaseConnection $connectionTest,
    ): int {
        try {
            $configuration->ensureIsValid();
            $transport = $configuration->transport();
        } catch (InvalidArgumentException) {
            $this->components->error('The game database configuration is incomplete or invalid.');

            return self::FAILURE;
        }

        $rows = [
            ['Configuration', 'valid'],
            ['Transport', $transport->value],
            ['SSH tunnel', 'not used'],
        ];
        $failed = false;

        if ($transport === GameDatabaseTransport::SshTunnel) {
            $tunnelResult = $tunnelTest->test();
            $rows[2] = ['SSH tunnel', $tunnelResult->status->value];
            $failed = $tunnelResult->failed();
        }

        if ($failed) {
            $rows[] = ['Database connection', 'not tested'];

            $this->table(['Check', 'Result'], $rows);

            return self::FAILURE;
        }

        $connectionResult = $connectionTest->test();
        $rows[] = ['Database connection', $connectionResult->status->value];
        $failed = $connectionResult->failed();

        $this->table(['Check', 'Result'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
