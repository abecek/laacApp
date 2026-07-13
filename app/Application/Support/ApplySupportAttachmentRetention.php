<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\SupportTicketStatus;
use App\Models\Support\SupportTicketAttachment;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\DatabaseManager;
use Throwable;

class ApplySupportAttachmentRetention
{
    public function __construct(
        private readonly SupportConfiguration $supportConfig,
        private readonly FilesystemFactory $filesystems,
        private readonly DatabaseManager $database,
        private readonly SupportOperationsLogger $logger,
    ) {}

    /**
     * Apply retention to one configured attachment batch.
     *
     * @return array{processed: int, deleted: int, archived: int, missing: int, failed: int}
     */
    public function applyBatch(): array
    {
        $summary = [
            'processed' => 0,
            'deleted' => 0,
            'archived' => 0,
            'missing' => 0,
            'failed' => 0,
        ];

        if (! $this->supportConfig->attachmentRetentionEnabled()) {
            return $summary;
        }

        $cutoff = now()->subSeconds($this->supportConfig->attachmentRetentionAfterSeconds());
        $attachments = SupportTicketAttachment::query()
            ->whereNull('retention_removed_at')
            ->whereHas('ticket', function ($query) use ($cutoff): void {
                $query
                    ->whereIn('status', [
                        SupportTicketStatus::Rejected->value,
                        SupportTicketStatus::Duplicated->value,
                        SupportTicketStatus::Closed->value,
                    ])
                    ->whereNotNull('closed_at')
                    ->where('closed_at', '<=', $cutoff);
            })
            ->orderBy('id')
            ->limit($this->supportConfig->attachmentRetentionBatchSize())
            ->get();

        foreach ($attachments as $attachment) {
            try {
                $result = $this->applyToAttachment($attachment);

                $summary['processed']++;
                $summary[$result]++;
                if ($result === 'missing') {
                    $this->logger->attachmentRetentionFileMissing(
                        (int) $attachment->getKey(),
                        (string) $attachment->path,
                    );
                }
                if (in_array($result, ['archived', 'deleted'], true)) {
                    $attachment->refresh();
                    $this->logger->attachmentRetentionApplied(
                        (int) $attachment->getKey(),
                        (int) $attachment->support_ticket_id,
                        (string) $attachment->retention_mode,
                        (string) $attachment->path,
                        $attachment->archived_path,
                    );
                }
            } catch (Throwable $exception) {
                $summary['failed']++;
                $this->logger->attachmentRetentionFailed((int) $attachment->getKey(), $exception);
            }
        }

        $this->logger->attachmentRetentionBatchFinished($summary);

        return $summary;
    }

    /**
     * Remove one attachment from hot storage and mark its metadata as retained.
     *
     * @return string|'deleted'|'archived'|'missing'
     *
     * @throws Throwable
     */
    private function applyToAttachment(SupportTicketAttachment $attachment): string
    {
        return $this->database->connection('app')->transaction(function () use ($attachment): string {
            /** @var SupportTicketAttachment|null $lockedAttachment */
            $lockedAttachment = SupportTicketAttachment::query()
                ->whereKey($attachment->getKey())
                ->lockForUpdate()
                ->first();

            if ($lockedAttachment === null || $lockedAttachment->retention_removed_at !== null) {
                return 'missing';
            }

            $disk = $this->filesystems->disk($this->supportConfig->attachmentDisk());
            $path = (string) $lockedAttachment->path;
            $mode = $this->supportConfig->attachmentRetentionMode();
            $archivedPath = null;
            $result = $mode === 'archive' ? 'archived' : 'deleted';

            if (! $disk->exists($path)) {
                $result = 'missing';
            } elseif ($mode === 'archive') {
                $archivedPath = $this->archivePath($lockedAttachment);
                $disk->makeDirectory(dirname($archivedPath));
                $disk->move($path, $archivedPath);

                $lockedAttachment->forceFill([
                    'retention_removed_at' => now(),
                    'retention_mode' => $mode,
                    'archived_path' => $archivedPath,
                ])->save();

                return $result;
            }

            if ($result === 'deleted') {
                $disk->delete($path);
            }

            $lockedAttachment->forceFill([
                'retention_removed_at' => now(),
                'retention_mode' => $mode,
                'archived_path' => $archivedPath,
            ])->save();

            return $result;
        });
    }

    private function archivePath(SupportTicketAttachment $attachment): string
    {
        $extension = pathinfo($attachment->path, PATHINFO_EXTENSION);
        $suffix = $extension !== '' ? '.'.$extension : '';

        return sprintf(
            '%s/%s/%d-%s%s',
            $this->supportConfig->attachmentRetentionArchiveDirectory(),
            now()->format('Y/m'),
            (int) $attachment->getKey(),
            pathinfo($attachment->path, PATHINFO_FILENAME) ?: 'attachment',
            $suffix,
        );
    }
}
