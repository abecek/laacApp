<?php

declare(strict_types=1);

namespace App\Jobs\GameGuild;

use App\Application\GameGuild\Recruitment\DeliverGuildInvitationMail;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use PDOException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

final class SendGuildInvitationMail implements ShouldBeUnique, ShouldQueue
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

    /** Retry only mail delivery, never the invitation or any game mutation. @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 1800];
    }

    /**
     * @throws QueryException|PDOException If delivery state cannot be persisted.
     * @throws TransportExceptionInterface If SMTP fails; normal queue retries apply.
     * @throws Throwable If delegated notification/transaction extensions fail.
     */
    public function handle(DeliverGuildInvitationMail $delivery): void
    {
        $delivery->deliver($this->eventId);
    }
}
