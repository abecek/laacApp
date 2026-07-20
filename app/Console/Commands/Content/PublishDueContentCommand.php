<?php

declare(strict_types=1);

namespace App\Console\Commands\Content;

use App\Application\Content\ContentOperationsLogger;
use App\Application\Content\PublishDueContent;
use Illuminate\Console\Command;
use Throwable;

final class PublishDueContentCommand extends Command
{
    protected $signature = 'content:publish-due';

    protected $description = 'Publish one batch of scheduled CMS entries whose publication time has arrived.';

    public function handle(PublishDueContent $publisher, ContentOperationsLogger $logger): int
    {
        try {
            $summary = $publisher->publishBatch();
        } catch (Throwable $exception) {
            $logger->dueContentPublicationCommandFailed($exception);
            $this->error('Due content publication failed. Check content operations logs for details.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Due content publication processed %d entries: %d published, %d skipped, %d failed.',
            $summary['processed'],
            $summary['published'],
            $summary['skipped'],
            $summary['failed'],
        ));

        return self::SUCCESS;
    }
}
