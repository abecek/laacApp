<?php

declare(strict_types=1);

namespace App\Jobs\GameHouse;

use App\Application\GameHouse\Auctions\DeliverHouseOutbidMail;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use PDOException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

final class SendHouseOutbidMail implements ShouldBeUnique, ShouldQueue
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

    /** Retry mail delivery only, never bidding or moving game funds. @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 1800];
    }

    /**
     * @throws QueryException|PDOException If delivery metadata cannot be persisted.
     * @throws TransportExceptionInterface If SMTP cannot confirm delivery.
     * @throws Throwable If notification/model/transaction lifecycle extensions fail.
     */
    public function handle(DeliverHouseOutbidMail $delivery): void
    {
        $delivery->deliver($this->eventId);
    }
}
