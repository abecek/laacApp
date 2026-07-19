<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Logging\Abstracts\DomainActivityLogger;
use Throwable;

class ContentOperationsLogger extends DomainActivityLogger
{
    /**
     * @param  array{scanned: int, referenced: int, fresh: int, deleted: int, failed: int}  $summary
     */
    public function orphanCleanupBatchFinished(array $summary): void
    {
        $this->info('content_media.orphan_cleanup_batch_finished', $summary);
    }

    public function orphanDeleted(string $path): void
    {
        $this->info('content_media.orphan_deleted', ['path' => $path]);
    }

    public function orphanDeletionFailed(string $path, Throwable $exception): void
    {
        $this->error('content_media.orphan_deletion_failed', [
            'path' => $path,
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

    public function orphanCleanupCommandFailed(Throwable $exception): void
    {
        $this->error('content_media.orphan_cleanup_command_failed', [
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

    protected function channelName(): string
    {
        return 'content_operations';
    }

    protected function loggerName(): string
    {
        return 'CONTENT_OPERATIONS_LOGGER';
    }
}
