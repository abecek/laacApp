<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Logging\Abstracts\DomainActivityLogger;
use Throwable;

class SupportOperationsLogger extends DomainActivityLogger
{
    /**
     * Log that one auto-close batch finished.
     *
     * @param  array{processed: int, skipped: int}  $summary
     */
    public function autoCloseResolvedBatchFinished(array $summary): void
    {
        $this->info('support_tickets.auto_close_resolved_batch_finished', $summary);
    }

    /**
     * Log one resolved ticket closed by support operations automation.
     */
    public function autoCloseResolvedTicketClosed(int $ticketId): void
    {
        $this->info('support_tickets.auto_close_resolved_ticket_closed', [
            'supportTicketId' => $ticketId,
        ]);
    }

    /**
     * Log an unexpected auto-close failure for one candidate ticket.
     */
    public function autoCloseResolvedTicketFailed(int $ticketId, Throwable $exception): void
    {
        $this->error('support_tickets.auto_close_resolved_ticket_failed', [
            'supportTicketId' => $ticketId,
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

    /**
     * Log that the auto-close command failed before it could finish normally.
     */
    public function autoCloseResolvedCommandFailed(Throwable $exception): void
    {
        $this->error('support_tickets.auto_close_resolved_command_failed', [
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

    /**
     * Log that one attachment retention batch finished.
     *
     * @param  array{processed: int, deleted: int, archived: int, missing: int, failed: int}  $summary
     */
    public function attachmentRetentionBatchFinished(array $summary): void
    {
        $this->info('support_tickets.attachment_retention_batch_finished', $summary);
    }

    /**
     * Log one attachment processed by retention.
     */
    public function attachmentRetentionApplied(
        int $attachmentId,
        int $ticketId,
        string $mode,
        string $path,
        ?string $archivedPath,
    ): void {
        $this->info('support_tickets.attachment_retention_applied', [
            'supportTicketAttachmentId' => $attachmentId,
            'supportTicketId' => $ticketId,
            'mode' => $mode,
            'path' => $path,
            'archivedPath' => $archivedPath,
        ]);
    }

    /**
     * Log a missing attachment file that was marked as retained.
     */
    public function attachmentRetentionFileMissing(int $attachmentId, string $path): void
    {
        $this->error('support_tickets.attachment_retention_file_missing', [
            'supportTicketAttachmentId' => $attachmentId,
            'path' => $path,
        ]);
    }

    /**
     * Log an unexpected retention failure for one candidate attachment.
     */
    public function attachmentRetentionFailed(int $attachmentId, Throwable $exception): void
    {
        $this->error('support_tickets.attachment_retention_failed', [
            'supportTicketAttachmentId' => $attachmentId,
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

    /**
     * Log that the retention command failed before it could finish normally.
     */
    public function attachmentRetentionCommandFailed(Throwable $exception): void
    {
        $this->error('support_tickets.attachment_retention_command_failed', [
            'exceptionClass' => get_class($exception),
            'exceptionMessage' => $exception->getMessage(),
        ]);
    }

    /**
     * Return the Laravel logging channel for support operations.
     */
    protected function channelName(): string
    {
        return 'support_operations';
    }

    /**
     * Return the standardized logger name used in support operation logs.
     */
    protected function loggerName(): string
    {
        return 'SUPPORT_OPERATIONS_LOGGER';
    }
}
