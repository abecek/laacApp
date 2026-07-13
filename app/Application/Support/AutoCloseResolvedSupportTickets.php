<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\SupportTicketStatus;
use App\Models\Support\SupportTicket;
use Illuminate\Database\DatabaseManager;
use Throwable;

class AutoCloseResolvedSupportTickets
{
    public function __construct(
        private readonly SupportConfiguration $supportConfig,
        private readonly DatabaseManager $database,
        private readonly SupportOperationsLogger $logger,
        private readonly SupportTicketNotificationSender $notificationSender,
    ) {}

    /**
     * Move one configured batch of old resolved tickets to Closed.
     *
     * @return array{processed: int, skipped: int}
     *
     * @throws Throwable
     */
    public function closeBatch(): array
    {
        if (! $this->supportConfig->autoCloseResolvedTicketsEnabled()) {
            return ['processed' => 0, 'skipped' => 0];
        }

        $cutoff = now()->subSeconds($this->supportConfig->autoCloseResolvedTicketsAfterSeconds());
        $tickets = SupportTicket::query()
            ->where('status', SupportTicketStatus::Resolved->value)
            ->where(function ($query) use ($cutoff): void {
                $query
                    ->where('last_activity_at', '<=', $cutoff)
                    ->orWhere(function ($fallbackQuery) use ($cutoff): void {
                        $fallbackQuery
                            ->whereNull('last_activity_at')
                            ->where('updated_at', '<=', $cutoff);
                    });
            })
            ->orderBy('id')
            ->limit($this->supportConfig->autoCloseResolvedTicketsBatchSize())
            ->get();

        $processed = 0;
        $skipped = 0;

        foreach ($tickets as $ticket) {
            try {
                $updated = $this->database->connection('app')->transaction(
                    function () use ($ticket): bool {
                        /** @var SupportTicket|null $lockedTicket */
                        $lockedTicket = SupportTicket::query()
                            ->whereKey($ticket->getKey())
                            ->lockForUpdate()
                            ->first();

                        if (
                            $lockedTicket === null ||
                            $lockedTicket->getRawOriginal('status') !== SupportTicketStatus::Resolved->value
                        ) {
                            return false;
                        }

                        $lockedTicket->forceFill([
                            'status' => SupportTicketStatus::Closed,
                            'closed_at' => now(),
                            'last_activity_at' => now(),
                        ])->save();

                        return true;
                    },
                );

                if ($updated) {
                    $processed++;
                    $this->logger->autoCloseResolvedTicketClosed((int) $ticket->getKey());
                    $this->notificationSender
                        ->sendStatusChangedNotification($ticket->refresh()->load('publicUser'));

                    continue;
                }

                $skipped++;
            } catch (Throwable $exception) {
                $skipped++;
                $this->logger->autoCloseResolvedTicketFailed((int) $ticket->getKey(), $exception);
            }
        }

        $summary = ['processed' => $processed, 'skipped' => $skipped];

        $this->logger->autoCloseResolvedBatchFinished($summary);

        return $summary;
    }
}
