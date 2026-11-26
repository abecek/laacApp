<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\SitemapGenerationResultData;
use App\Application\Content\Events\ContentEntryPublished;
use App\Application\Logging\Abstracts\DomainActivityLogger;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.TooManyPublicMethods") */
class ContentOperationsLogger extends DomainActivityLogger
{
    /** Log rejected editor structure without recording its body or full Livewire payload. */
    public function richEditorPayloadNestingRejected(string $requestRoute, int $maxDepth): void
    {
        $this->error('content_editor.payload_nesting_rejected', [
            'requestRoute' => $requestRoute,
            'maxDepth' => $maxDepth,
        ]);
    }

    /** Log a failed CMS write without recording the query or editor content. */
    public function cmsPageSaveFailed(?int $contentEntryId, QueryException $exception): void
    {
        $this->error('content_editor.cms_page_save_failed', [
            'contentEntryId' => $contentEntryId,
            'connection' => $exception->getConnectionName(),
            'exceptionClass' => $exception::class,
            'sqlState' => $exception->getCode(),
        ]);
    }

    public function dueContentPublished(ContentEntryPublished $event): void
    {
        $this->info('content_publication.due_entry_published', [
            'contentEntryId' => $event->contentEntryId,
            'contentType' => $event->type->value,
            'publishedAt' => $event->publishedAt->toIso8601String(),
            'normalizedAt' => $event->normalizedAt->toIso8601String(),
        ]);
    }

    public function dueContentPublicationFailed(int $contentEntryId, Throwable $exception): void
    {
        $this->error('content_publication.due_entry_failed', [
            'contentEntryId' => $contentEntryId,
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

    /**
     * @param  array{processed: int, published: int, skipped: int, failed: int}  $summary
     */
    public function dueContentPublicationBatchFinished(array $summary): void
    {
        $this->info('content_publication.due_batch_finished', $summary);
    }

    public function dueContentPublicationCommandFailed(Throwable $exception): void
    {
        $this->error('content_publication.due_command_failed', [
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

    /** Record a sitemap publication summary without logging catalog content. */
    public function sitemapGenerated(SitemapGenerationResultData $result): void
    {
        $this->info('content_sitemap.generated', [
            'urlCount' => $result->urlCount,
            'duplicateCount' => $result->duplicateCount,
            'byteCount' => $result->byteCount,
        ]);
    }

    /** Record the failure type and message for operator diagnosis. */
    public function sitemapGenerationFailed(Throwable $exception): void
    {
        $this->error('content_sitemap.generation_failed', [
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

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

    public function mediaAssetStorageFailed(string $disk, Throwable $exception): void
    {
        $this->error('content_media.asset_storage_failed', [
            'disk' => $disk,
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

    public function mediaAssetPurged(int $mediaAssetId): void
    {
        $this->info('content_media.asset_purged', ['mediaAssetId' => $mediaAssetId]);
    }

    public function mediaAssetPurgeFailed(int $mediaAssetId, Throwable $exception): void
    {
        $this->error('content_media.asset_purge_failed', [
            'mediaAssetId' => $mediaAssetId,
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

    /** @param array{processed:int,purged:int,referenced:int,failed:int} $summary */
    public function mediaAssetPurgeBatchFinished(array $summary): void
    {
        $this->info('content_media.asset_purge_batch_finished', $summary);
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
