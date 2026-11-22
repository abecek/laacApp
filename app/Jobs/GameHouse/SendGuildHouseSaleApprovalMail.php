<?php

declare(strict_types=1);

namespace App\Jobs\GameHouse;

use App\Application\GameHouse\Auctions\NotifyGuildHouseSaleApprovers;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

final class SendGuildHouseSaleApprovalMail implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $mailId) {}

    public function uniqueId(): string
    {
        return (string) $this->mailId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 1800];
    }

    /** @throws QueryException|TransportExceptionInterface|Throwable If the intent cannot be processed or delivered. */
    public function handle(NotifyGuildHouseSaleApprovers $mail): void
    {
        $mail->deliver($this->mailId);
    }
}
