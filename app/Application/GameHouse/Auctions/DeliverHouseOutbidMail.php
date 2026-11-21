<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameHouse\HouseConfiguration;
use App\Application\GameHouse\Notifications\HouseOutbidNotification;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameHouse\HouseAuctionHold;
use App\Models\GameHouse\HouseOutbidMail;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use PDOException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class DeliverHouseOutbidMail
{
    public function __construct(
        private DatabaseManager $database,
        private HouseConfiguration $configuration,
    ) {}

    /**
     * Serialize delivery; never redirect financial history to a changed email or reassigned game account.
     *
     * @throws QueryException|PDOException If delivery metadata cannot be read or committed.
     * @throws TransportExceptionInterface If SMTP cannot confirm delivery; the queue retries this intent.
     * @throws Throwable If notification, model or transaction lifecycle extensions fail.
     */
    public function deliver(int $eventId): void
    {
        $this->database->connection('app')->transaction(function () use ($eventId): void {
            $mail = HouseOutbidMail::query()
                ->lockForUpdate()
                ->find($eventId);
            if ($mail === null || $mail->sent_at !== null || $mail->discarded_at !== null) {
                return;
            }
            $hold = HouseAuctionHold::query()
                ->with('character')
                ->find($mail->hold_id);
            $user = User::query()
                ->lockForUpdate()
                ->find($mail->user_id);
            $link = $user?->gameAccountLinks()
                ->whereKey($mail->link_id)
                ->where('status', GameAccountLinkStatus::Active)
                ->first();
            if (! $this->configuration->isOutbidMailEnabled() || ! $this->isCurrentRecipient($mail, $user)
                || ! $this->isOriginalOwner($mail, $hold, $link)) {
                $mail->update(['discarded_at' => now()]);

                return;
            }
            $user->notify(new HouseOutbidNotification($mail));
            $mail->update(['sent_at' => now()]);
        });
    }

    /** Address changes invalidate the private recipient snapshot instead of redirecting financial history. */
    private function isCurrentRecipient(HouseOutbidMail $mail, ?User $user): bool
    {
        return $user !== null && $user->status !== PublicUserStatus::Deleted
            && $user->email_verified_at !== null && $user->email === $mail->recipient_email;
    }

    /** Preserve the original account/character binding, including its driver scope, at delivery time. */
    private function isOriginalOwner(
        HouseOutbidMail $mail,
        ?HouseAuctionHold $hold,
        ?UserGameAccountLink $link,
    ): bool {
        return $hold !== null && $link !== null && $hold->user_id === $mail->user_id
            && $link->external_account_id === $hold->external_account_id
            && $hold->character?->external_account_id === $hold->external_account_id
            && $hold->character->external_character_id === $hold->external_character_id
            && $link->only(['server_key', 'driver_key', 'driver_profile'])
                === $hold->character->only(['server_key', 'driver_key', 'driver_profile']);
    }
}
