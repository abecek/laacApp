<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\PreviewGameCharacters;
use App\Application\GameDriver\SynchronizeGameCharacters;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncMode;
use Illuminate\Console\Command;

final class SynchronizeGameCharactersCommand extends Command
{
    protected $signature = 'game:sync:characters
        {--mode=bulk : Synchronization mode: bulk or delta}
        {--dry-run : Read and validate all batches without publishing or recording synchronization state}';

    protected $description = 'Synchronize canonical character data through the active game driver.';

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    public function handle(
        SynchronizeGameCharacters $synchronizer,
        PreviewGameCharacters $previewer,
    ): int {
        $mode = GameSyncMode::tryFrom((string) $this->option('mode'));

        if (! in_array($mode, [GameSyncMode::Bulk, GameSyncMode::Delta], true)) {
            $this->components->error('The --mode option must be bulk or delta.');

            return self::INVALID;
        }

        $dryRun = (bool) $this->option('dry-run');
        $result = $dryRun ? $previewer->preview($mode) : $synchronizer->synchronize($mode);
        $this->renderResult($result, $dryRun);

        return $result->successful() ? self::SUCCESS : self::FAILURE;
    }

    private function renderResult(GameSyncResultData $result, bool $dryRun): void
    {
        $this->table(['Property', 'Value'], [
            ['Status', $result->status->value],
            ['Run ID', $result->runId === null ? 'not started' : (string) $result->runId],
            [
                'Failure category',
                $result->failureCategory instanceof GameDriverFailureCategory
                    ? $result->failureCategory->value
                    : 'none',
            ],
            ['Read', (string) $result->read],
            ['Created', (string) $result->created],
            ['Updated', (string) $result->updated],
            ['Missing', (string) $result->missing],
            ['Execution', $dryRun ? 'dry run' : 'publish'],
        ]);
        $this->line($result->message);
    }
}
