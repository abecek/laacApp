<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Events\ContentEntryPublished;
use App\Domain\Content\ContentStatus;
use App\Models\Content\ContentEntry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Throwable;

final readonly class PublishDueContent
{
    public function __construct(
        private ContentPublicationConfiguration $configuration,
        private DatabaseManager $database,
        private Dispatcher $events,
        private ContentOperationsLogger $logger,
    ) {}

    /**
     * Normalize one batch of due scheduled entries to the explicit Published status.
     *
     * @return array{processed: int, published: int, skipped: int, failed: int}
     */
    public function publishBatch(): array
    {
        $summary = ['processed' => 0, 'published' => 0, 'skipped' => 0, 'failed' => 0];

        if (! $this->configuration->enabled()) {
            $this->logger->dueContentPublicationBatchFinished($summary);

            return $summary;
        }

        $normalizedAt = now()->toImmutable();
        $candidates = ContentEntry::query()
            ->where('status', ContentStatus::Scheduled->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $normalizedAt)
            ->orderBy('published_at')
            ->orderBy('id')
            ->limit($this->configuration->batchSize())
            ->get(['id']);

        foreach ($candidates as $candidate) {
            $summary['processed']++;

            try {
                $event = $this->publishCandidate((int) $candidate->getKey(), $normalizedAt);

                if ($event === null) {
                    $summary['skipped']++;

                    continue;
                }

                $this->events->dispatch($event);
                $this->logger->dueContentPublished($event);
                $summary['published']++;
            } catch (Throwable $exception) {
                $summary['failed']++;
                $this->logger->dueContentPublicationFailed((int) $candidate->getKey(), $exception);
            }
        }

        $this->logger->dueContentPublicationBatchFinished($summary);

        return $summary;
    }

    private function publishCandidate(int $contentEntryId, CarbonImmutable $normalizedAt): ?ContentEntryPublished
    {
        return $this->database->connection('app')->transaction(
            function () use ($contentEntryId, $normalizedAt): ?ContentEntryPublished {
                /** @var ContentEntry|null $entry */
                $entry = ContentEntry::query()
                    ->whereKey($contentEntryId)
                    ->lockForUpdate()
                    ->first();

                if (
                    $entry === null
                    || $entry->status !== ContentStatus::Scheduled
                    || $entry->published_at === null
                    || $entry->published_at->isAfter($normalizedAt)
                ) {
                    return null;
                }

                $entry->forceFill(['status' => ContentStatus::Published])->save();

                return new ContentEntryPublished(
                    contentEntryId: (int) $entry->getKey(),
                    type: $entry->type,
                    publishedAt: $entry->published_at,
                    normalizedAt: $normalizedAt,
                );
            },
        );
    }
}
