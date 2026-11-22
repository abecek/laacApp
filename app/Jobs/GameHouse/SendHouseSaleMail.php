<?php

declare(strict_types=1);

namespace App\Jobs\GameHouse;

use App\Application\GameHouse\Notifications\HouseSaleNotification;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameHouse\HouseSaleMail;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use PDOException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class SendHouseSaleMail implements ShouldBeUnique, ShouldQueue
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

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 1800];
    }

    /** @throws QueryException|PDOException|TransportExceptionInterface|Throwable If delivery cannot be finalized. */
    public function handle(DatabaseManager $database): void
    {
        $database->connection('app')->transaction(function (): void {
            $notice = HouseSaleMail::query()->lockForUpdate()->find($this->eventId);
            if ($notice === null || $notice->sent_at !== null || $notice->discarded_at !== null) {
                return;
            }
            $user = User::query()->lockForUpdate()->find($notice->user_id);
            if ($user === null || $user->status === PublicUserStatus::Deleted || ! $user->hasVerifiedEmail()
                || $user->email !== $notice->recipient_email || ! $user->gameAccountLinks()
                    ->whereKey($notice->link_id)->where('status', GameAccountLinkStatus::Active)->exists()) {
                $notice->update(['discarded_at' => now()]);

                return;
            }
            $user->notify(new HouseSaleNotification($notice));
            $notice->update(['sent_at' => now()]);
        });
    }
}
