<?php

declare(strict_types=1);

namespace App\Console\Commands\Content;

use App\Application\Content\ContentOperationsLogger;
use App\Application\Content\DeleteOrphanedContentMedia;
use Illuminate\Console\Command;
use Throwable;

class DeleteOrphanedContentMediaCommand extends Command
{
    protected $signature = 'content:media:delete-orphans';

    protected $description = 'Delete one batch of old CMS media files that are not referenced by saved content.';

    public function handle(
        DeleteOrphanedContentMedia $cleanup,
        ContentOperationsLogger $logger,
    ): int {
        try {
            $summary = $cleanup->applyBatch();
        } catch (Throwable $exception) {
            $logger->orphanCleanupCommandFailed($exception);
            $this->error('Content media cleanup failed. Check content operations logs for details.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Content media cleanup scanned %d files: %d referenced, %d fresh, %d deleted, %d failed.',
            $summary['scanned'],
            $summary['referenced'],
            $summary['fresh'],
            $summary['deleted'],
            $summary['failed'],
        ));

        return self::SUCCESS;
    }
}
