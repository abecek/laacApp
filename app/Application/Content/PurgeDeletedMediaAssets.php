<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Models\Content\MediaAsset;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use RuntimeException;
use Throwable;

final readonly class PurgeDeletedMediaAssets
{
    public function __construct(
        private ContentMediaConfiguration $configuration,
        private MediaAssetUsageCatalog $usage,
        private FilesystemFactory $filesystems,
        private ContentOperationsLogger $logger,
    ) {}

    /** @return array{processed:int,purged:int,referenced:int,failed:int} */
    public function applyBatch(): array
    {
        $summary = ['processed' => 0, 'purged' => 0, 'referenced' => 0, 'failed' => 0];

        if (! $this->configuration->orphanCleanupEnabled()) {
            return $summary;
        }

        $assets = MediaAsset::onlyTrashed()
            ->with('variants')
            ->whereNull('purged_at')
            ->where('deleted_at', '<=', now()->subSeconds($this->configuration->orphanGraceSeconds()))
            ->orderBy('id')
            ->limit($this->configuration->orphanCleanupBatchSize())
            ->get();

        foreach ($assets as $asset) {
            $summary['processed']++;

            if ($this->usage->count($asset) > 0) {
                $summary['referenced']++;

                continue;
            }

            try {
                foreach ($asset->variants as $variant) {
                    $this->deleteIfPresent($variant->disk, $variant->path);
                }
                $this->deleteIfPresent($asset->disk, $asset->path);
                $asset->forceFill(['purged_at' => now()])->save();
                $summary['purged']++;
                $this->logger->mediaAssetPurged((int) $asset->getKey());
            } catch (Throwable $exception) {
                $summary['failed']++;
                $this->logger->mediaAssetPurgeFailed((int) $asset->getKey(), $exception);
            }
        }

        $this->logger->mediaAssetPurgeBatchFinished($summary);

        return $summary;
    }

    private function deleteIfPresent(string $diskName, string $path): void
    {
        $disk = $this->filesystems->disk($diskName);

        if ($disk->exists($path) && ! $disk->delete($path)) {
            throw new RuntimeException('A retired media file could not be removed from storage.');
        }
    }
}
