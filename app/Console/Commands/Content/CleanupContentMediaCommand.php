<?php

declare(strict_types=1);

namespace App\Console\Commands\Content;

use App\Application\Content\ContentOperationsLogger;
use App\Application\Content\DeleteOrphanedContentMedia;
use App\Application\Content\PurgeDeletedMediaAssets;
use Illuminate\Console\Command;
use Throwable;

class CleanupContentMediaCommand extends Command
{
    protected $signature = 'content:media:cleanup';

    protected $description = 'Purge retired library assets and delete legacy CMS media that is no longer referenced.';

    public function handle(
        PurgeDeletedMediaAssets $purge,
        DeleteOrphanedContentMedia $cleanup,
        ContentOperationsLogger $logger,
    ): int {
        try {
            $purgeSummary = $purge->applyBatch();
            $summary = $cleanup->applyBatch();
        } catch (Throwable $exception) {
            $logger->orphanCleanupCommandFailed($exception);
            $this->error('Content media cleanup failed. Check content operations logs for details.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Media library purge processed %d assets: %d purged, %d still referenced, %d failed.',
            $purgeSummary['processed'],
            $purgeSummary['purged'],
            $purgeSummary['referenced'],
            $purgeSummary['failed'],
        ));
        $this->info(sprintf(
            'Legacy media cleanup scanned %d files: %d referenced, %d fresh, %d deleted, %d failed.',
            $summary['scanned'],
            $summary['referenced'],
            $summary['fresh'],
            $summary['deleted'],
            $summary['failed'],
        ));

        return self::SUCCESS;
    }
}
