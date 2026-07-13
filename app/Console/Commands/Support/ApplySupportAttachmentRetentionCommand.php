<?php

declare(strict_types=1);

namespace App\Console\Commands\Support;

use App\Application\Support\ApplySupportAttachmentRetention;
use App\Application\Support\SupportOperationsLogger;
use Illuminate\Console\Command;
use Throwable;

class ApplySupportAttachmentRetentionCommand extends Command
{
    protected $signature = 'support:tickets:apply-attachment-retention';

    protected $description = 'Apply retention to one batch of old support ticket attachments.';

    public function handle(
        ApplySupportAttachmentRetention $attachmentRetention,
        SupportOperationsLogger $logger,
    ): int {
        try {
            $summary = $attachmentRetention->applyBatch();
        } catch (Throwable $exception) {
            $logger->attachmentRetentionCommandFailed($exception);
            $this->error('Attachment retention failed. Check support operations logs for details.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Attachment retention processed %d files: %d deleted, %d archived, %d missing, %d failed.',
            $summary['processed'],
            $summary['deleted'],
            $summary['archived'],
            $summary['missing'],
            $summary['failed'],
        ));

        return self::SUCCESS;
    }
}
