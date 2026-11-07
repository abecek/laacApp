<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Application\GameBan\Notifications\GameAccountBanNotification;
use App\Domain\Auth\PublicUserStatus;
use App\Models\GameBan\GameAccountBanControl;
use App\Models\GameBan\GameBanNotification;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final readonly class DeliverGameBanNotification
{
    public function __construct(private DatabaseManager $database, private GameBanTargets $targets) {}

    /**
     * Serialize delivery per event and recheck the private recipient boundary before contacting mail transport.
     * A transport failure rolls back sent_at so queue retries can deliver the same durable intent.
     *
     * @throws QueryException If recipient validation or the durable delivery transaction fails.
     * @throws TransportExceptionInterface If the configured mail transport rejects or cannot confirm delivery.
     */
    public function deliver(int $eventId): void
    {
        $this->database->connection('app')->transaction(function () use ($eventId): void {
            // Ban publication locks the user before its outbox row; preserve that order during delivery.
            $user = User::query()->where('id', GameBanNotification::query()->select('user_id')->whereKey($eventId))
                ->lockForUpdate()->first();
            $event = GameBanNotification::query()->lockForUpdate()->find($eventId);
            if ($event === null || $event->sent_at !== null || $event->discarded_at !== null) {
                return;
            }
            if ($user === null || ! $this->eligible($event, $user)) {
                $event->update(['discarded_at' => now('UTC')]);

                return;
            }
            $user->notify(new GameAccountBanNotification($event));
            $event->update(['sent_at' => now('UTC')]);
        });
    }

    /**
     * Reject changed owners, addresses, source scopes, and obsolete mail before disclosing a reason.
     *
     * @throws QueryException If recipient ownership or current ban state cannot be read.
     */
    private function eligible(GameBanNotification $event, User $user): bool
    {
        if ($user->status === PublicUserStatus::Deleted || $user->email !== $event->recipient_email
            || ! $this->targets->stillMatches(
                $user, $event->link_id, $event->external_account_id, $event->identity_fingerprint,
            )) {
            return false;
        }
        $link = $this->targets->link($user);
        if ($link === null || $link->server_key !== $event->server_key || $link->driver_key !== $event->driver_key
            || $link->driver_profile !== $event->driver_profile) {
            return false;
        }
        if ($event->event === 'lifted') {
            return true;
        }

        return $this->hasOngoingBan($event, $user);
    }

    /** @throws QueryException If the locally confirmed, unexpired ban cannot be inspected. */
    private function hasOngoingBan(GameBanNotification $event, User $user): bool
    {
        $control = GameAccountBanControl::query()->where('user_id', $user->id)->where('link_id', $event->link_id)
            ->where('identity_fingerprint', $event->identity_fingerprint)
            ->where('banned_at', $event->banned_at)->first();

        return $user->status === PublicUserStatus::Banned && $control !== null
            && ($control->expires_at === 0
                || ($control->expires_at !== null && $control->expires_at >= now()->timestamp));
    }
}
