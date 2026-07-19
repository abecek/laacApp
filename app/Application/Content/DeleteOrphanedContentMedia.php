<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Models\Content\ContentEntryTranslation;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use RuntimeException;
use Throwable;

class DeleteOrphanedContentMedia
{
    public function __construct(
        private readonly ContentMediaConfiguration $mediaConfig,
        private readonly ContentMediaReferenceExtractor $referenceExtractor,
        private readonly FilesystemFactory $filesystems,
        private readonly ContentOperationsLogger $logger,
    ) {}

    /**
     * Delete one configured batch of managed files that no saved translation references.
     *
     * Soft-deleted entries remain represented by their translation rows and therefore retain their media.
     *
     * @return array{scanned: int, referenced: int, fresh: int, deleted: int, failed: int}
     *
     * @throws Throwable
     */
    public function applyBatch(): array
    {
        $summary = [
            'scanned' => 0,
            'referenced' => 0,
            'fresh' => 0,
            'deleted' => 0,
            'failed' => 0,
        ];

        if (! $this->mediaConfig->orphanCleanupEnabled()) {
            return $summary;
        }

        $referencedPaths = $this->referencedPaths();
        $disk = $this->filesystems->disk($this->mediaConfig->disk());
        $cutoffTimestamp = now()->subSeconds($this->mediaConfig->orphanGraceSeconds())->getTimestamp();

        foreach ($disk->allFiles($this->mediaConfig->directory()) as $path) {
            if ($summary['deleted'] >= $this->mediaConfig->orphanCleanupBatchSize()) {
                break;
            }

            $summary['scanned']++;

            if (isset($referencedPaths[$path])) {
                $summary['referenced']++;

                continue;
            }

            try {
                if ($disk->lastModified($path) > $cutoffTimestamp) {
                    $summary['fresh']++;

                    continue;
                }

                if (! $disk->delete($path)) {
                    throw new RuntimeException('The configured filesystem did not delete the orphaned media file.');
                }

                $summary['deleted']++;
                $this->logger->orphanDeleted($path);
            } catch (Throwable $exception) {
                $summary['failed']++;
                $this->logger->orphanDeletionFailed($path, $exception);
            }
        }

        $this->logger->orphanCleanupBatchFinished($summary);

        return $summary;
    }

    /**
     * @return array<string, true>
     *
     * @throws Throwable
     */
    private function referencedPaths(): array
    {
        $paths = [];

        ContentEntryTranslation::query()
            ->whereNotNull('body')
            ->select(['id', 'body'])
            ->orderBy('id')
            ->chunkById(200, function ($translations) use (&$paths): void {
                foreach ($translations as $translation) {
                    foreach ($this->referenceExtractor->fromHtml($translation->body) as $path) {
                        if ($this->mediaConfig->managesPath($path)) {
                            $paths[$path] = true;
                        }
                    }
                }
            });

        return $paths;
    }
}
