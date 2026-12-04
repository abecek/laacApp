<?php

declare(strict_types=1);

namespace App\Jobs\GameCharacter;

use App\Application\GameCharacter\Deletion\DeliverCharacterDeletionNotification;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SendCharacterDeletionNotification implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $eventId) {}

    public function uniqueId(): string
    {
        return (string) $this->eventId;
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    /** Retry the mail transport only, never the original TFS mutation. */
    public function handle(DeliverCharacterDeletionNotification $delivery): void
    {
        $delivery->deliver($this->eventId);
    }
}
