<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameHouse\Notifications\GuildHouseRentReviewNotification;
use App\Application\GameHouse\Notifications\HouseRentRepossessionNotification;
use App\Domain\Auth\PublicUserStatus;
use App\Models\GameHouse\HouseRentMail;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\Notification as MailNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") The outbox holds a per-message cache lease during delivery. */
final readonly class DeliverHouseRentMail
{
    public function __construct(private HouseRentConfiguration $configuration) {}

    /**
     * Deliver committed notices independently of the queue and the rent collection mode.
     *
     * @throws QueryException If the outbox cannot be read or another attempt cannot be scheduled.
     * @throws Throwable If an outbox retrieval listener or error reporter fails.
     */
    public function run(): void
    {
        if (! $this->configuration->isMailEnabled()) {
            return;
        }
        $ids = HouseRentMail::query()
            ->whereNull('sent_at')
            ->whereNull('discarded_at')
            ->where('next_attempt_at', '<=', time())
            ->orderBy('next_attempt_at')
            ->orderBy('id')
            ->limit(100)
            ->pluck('id');
        foreach ($ids as $id) {
            try {
                Cache::lock('house-rent:mail:'.$id, 300)->get(fn () => $this->deliver($id));
            } catch (Throwable $exception) {
                report($exception);
                HouseRentMail::query()->whereKey($id)
                    ->whereNull('sent_at')
                    ->whereNull('discarded_at')
                    ->update(['next_attempt_at' => time() + 60]);
            }
        }
    }

    /**
     * Recheck the leased message and its recipient before sending.
     *
     * @throws QueryException If the message or recipient cannot be read or delivery cannot be recorded.
     * @throws TransportExceptionInterface If the mail transport fails.
     * @throws Throwable If a model, notification or view listener fails.
     */
    private function deliver(int $id): void
    {
        $mail = HouseRentMail::query()->find($id);
        if ($mail === null || $mail->sent_at !== null || $mail->discarded_at !== null
            || $mail->next_attempt_at > time()) {
            return;
        }
        $user = User::query()->find($mail->user_id);
        if ($user === null || $user->status === PublicUserStatus::Deleted || ! $user->hasVerifiedEmail()
            || $user->email !== $mail->recipient_email) {
            $mail->update(['discarded_at' => now()]);

            return;
        }
        Notification::sendNow($user, $this->getNotification($mail), ['mail']);
        $mail->update(['sent_at' => now()]);
    }

    /** Rebuild the existing notification from its durable recipient-specific facts. */
    private function getNotification(HouseRentMail $mail): MailNotification
    {
        $payload = $mail->payload;

        return match ($payload['kind']) {
            'review' => new GuildHouseRentReviewNotification(
                $payload['houseId'], $payload['houseName'], $payload['amount'],
            ),
            'repossession' => new HouseRentRepossessionNotification(
                $payload['label'], $payload['reason'], $payload['itemRecipientId'],
            ),
        };
    }
}
