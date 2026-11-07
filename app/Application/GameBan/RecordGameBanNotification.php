<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Models\GameBan\GameAccountBanControl;
use App\Models\GameBan\GameBanNotification;
use App\Models\User;
use Illuminate\Database\QueryException;

final readonly class RecordGameBanNotification
{
    /**
     * Record one imposition per source account/start time/owner, even after source metadata or expiry changes.
     * Call within the same app transaction as publishing the ban control.
     *
     * @throws QueryException If the durable notification intent cannot be recorded.
     */
    public function imposed(User $user, GameAccountBanControl $control): void
    {
        $this->record($user, $control, 'imposed', $control->moderator_name);
    }

    /**
     * Explicit lifts and verified early source removals are events; ordinary expiry never produces mail.
     *
     * @throws QueryException If the durable notification intent cannot be recorded.
     */
    public function lifted(User $user, GameAccountBanControl $control, ?string $actor = null): void
    {
        $this->record($user, $control, 'lifted', $actor);
    }

    /**
     * A vanished timed row after its deadline is expiry, not evidence of an early lift.
     *
     * @throws QueryException If a confirmed early-removal intent cannot be recorded.
     */
    public function removed(User $user, GameAccountBanControl $control): void
    {
        if ($control->expires_at === 0
            || ($control->expires_at !== null && $control->expires_at >= now()->timestamp)) {
            $this->lifted($user, $control);
        }
    }

    /**
     * Capture a confirmed earlier deadline before the control changes; zero means a formerly permanent ban.
     *
     * @throws QueryException If the shortening notice cannot be recorded with the confirmed transition.
     */
    public function shortened(User $user, GameAccountBanControl $control, int $expiresAt, ?string $actor = null): void
    {
        $previous = $control->expires_at;
        if ($previous === null || $expiresAt === 0 || $expiresAt < now()->timestamp
            || ($previous !== 0 && $expiresAt >= $previous)) {
            return;
        }
        $snapshot = clone $control;
        $snapshot->expires_at = $expiresAt;
        $this->record($user, $snapshot, 'shortened', $actor, $previous);
    }

    /** @throws QueryException If a new event cannot be inserted atomically with its portal transition. */
    private function record(
        User $user,
        GameAccountBanControl $control,
        string $event,
        ?string $actor,
        ?int $previousExpiry = null,
    ): void {
        if ($control->banned_at === null) {
            return;
        }
        $scope = $control->only(['server_key', 'driver_key', 'driver_profile', 'external_account_id']);
        $identity = [
            $scope, $control->banned_at, $user->id, $control->identity_fingerprint, $event,
        ];
        if ($event === 'shortened') {
            $identity[] = [$previousExpiry, $control->expires_at];
        }
        $key = hash('sha256', serialize($identity));
        $notification = GameBanNotification::query()->firstOrCreate(['message_key' => $key], $scope + [
            'event' => $event, 'user_id' => $user->id, 'link_id' => $control->link_id,
            'recipient_email' => $user->email, 'identity_fingerprint' => $control->identity_fingerprint,
            'banned_at' => $control->banned_at, 'expires_at' => $control->expires_at,
            'reason' => $control->ban_reason, 'moderator_name' => $actor,
            'previous_expires_at' => $previousExpiry,
        ]);
        if ($event === 'imposed' && $notification->sent_at === null && $notification->discarded_at === null) {
            $notification->fill([
                'reason' => $control->ban_reason, 'expires_at' => $control->expires_at, 'moderator_name' => $actor,
            ]);
            if ($notification->isDirty()) {
                $notification->save();
            }
        }
    }
}
