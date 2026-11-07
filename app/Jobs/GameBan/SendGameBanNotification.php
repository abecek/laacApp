<?php

declare(strict_types=1);

namespace App\Jobs\GameBan;

use App\Application\GameBan\DeliverGameBanNotification;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class SendGameBanNotification implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $eventId) {}

    public function uniqueId(): string
    {
        return (string) $this->eventId;
    }

    /**
     * Retry transient SMTP failures without retrying the original TFS ban write.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 1800];
    }

    /**
     * @throws QueryException If the durable delivery state cannot be read or committed.
     * @throws TransportExceptionInterface If mail delivery fails; normal queue retry policy applies.
     */
    public function handle(DeliverGameBanNotification $delivery): void
    {
        $delivery->deliver($this->eventId);
    }
}
