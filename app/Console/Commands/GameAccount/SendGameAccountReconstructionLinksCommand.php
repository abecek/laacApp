<?php

declare(strict_types=1);

namespace App\Console\Commands\GameAccount;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\SendGameAccountReconstructionLinks;
use Illuminate\Console\Command;
use Throwable;

/** @SuppressWarnings("PHPMD.LongClassName") */
final class SendGameAccountReconstructionLinksCommand extends Command
{
    protected $signature = 'game:accounts:send-reconstruction-links
        {--dry-run : Report the batch that would be mailed without issuing links}';

    protected $description = 'Mail one bounded batch of one-time game-account reconstruction links.';

    public function handle(SendGameAccountReconstructionLinks $delivery): int
    {
        try {
            $result = $delivery->send((bool) $this->option('dry-run'));
        } catch (GameAccountOperationException $exception) {
            $this->components->error($exception->getMessage());
            $this->line('Failure category: '.$exception->failureCategory->value);

            return self::FAILURE;
        } catch (Throwable $exception) {
            // A raw mail or database exception carries hosts and credentials, so the console gets a
            // bounded summary and the full detail goes to the application log.
            report($exception);
            $this->components->error('Reconstruction link delivery failed unexpectedly.');
            $this->line('Exception class: '.$exception::class);
            $this->line('See the application log for details.');

            return self::FAILURE;
        }

        $this->table(['Property', 'Value'], [
            ['Mode', $result->dryRun ? 'dry-run' : 'write'],
            ['Lapsed links swept', (string) $result->expiredSwept],
            ['Selected', (string) $result->selected],
            ['Sent', (string) $result->sent],
            ['Delivery failures', (string) $result->failed],
            ['Duration', $result->durationMs.' ms'],
        ]);

        return $result->failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
