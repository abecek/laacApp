<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\Notifications\HousePremiumExpiryNotification;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HousePossessionCase;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Coordinates game and verified officer reminders.
 */
final readonly class NotifyHousePremiumExpiry
{
    public const OPERATION = 'house.premium.notice.v1';

    public function __construct(
        private HouseRentConfiguration $configuration,
        private HouseNoticeRecipients $recipients,
        private GameBridgeConnection $bridge,
    ) {}

    /**
     * Under the house lock, record one due reminder and publish its email only after commit.
     *
     * @throws InvalidArgumentException If the premium reminder interval is invalid.
     * @throws GameDriverOperationException If the active source driver cannot initialize.
     * @throws JsonException If the premium notice payload cannot be encoded.
     * @throws QueryException If recipients cannot be read or the reminder cannot be persisted.
     * @throws Throwable If a model lifecycle listener or a notification dispatch hook fails.
     */
    public function queue(
        GameHouse $house,
        HousePossessionCase $case,
        GameCharacter $character,
        ?int $userId,
        ?GameGuild $guild = null,
    ): void {
        $now = time();
        $inReview = $case->state === 'review';
        if (! $inReview && ($case->protected_until <= $now || ($case->next_premium_notice_at ?? 0) > $now)) {
            return;
        }
        if ($this->isGameNoticeAvailable()) {
            $this->queueGameMessage($house, $case, $character, $userId, $guild, $now);
        }
        if ($this->configuration->isMailEnabled()) {
            $notification = new HousePremiumExpiryNotification(
                $house->id, $house->name, $character->name, $case->protected_until, $case->reason, $case->state,
            );
            if ($guild !== null) {
                foreach ($this->recipients->guildOfficers($guild) as $recipient) {
                    $recipient->notify($notification);
                }
            } elseif ($userId !== null) {
                User::query()->whereNotNull('email_verified_at')->find($userId)?->notify($notification);
            }
        }
        $case->update([
            'next_premium_notice_at' => $now + $this->configuration->getSeconds('premium_reminder_interval'),
        ]);
    }

    /**
     * Check the live consumer before issuing a presentation-only command.
     *
     * @throws GameDriverOperationException If the active source driver cannot initialize.
     */
    private function isGameNoticeAvailable(): bool
    {
        try {
            $this->bridge->requireOperation(self::OPERATION);

            return true;
        } catch (GameBridgeException) {
            return false;
        }
    }

    /**
     * Persist a short-lived, immutable game message with the exact ownership and premium identity.
     *
     * @throws JsonException If the premium notice payload cannot be encoded.
     * @throws QueryException If the bridge command cannot be persisted.
     * @throws Throwable If a bridge command model lifecycle listener fails.
     */
    private function queueGameMessage(
        GameHouse $house,
        HousePossessionCase $case,
        GameCharacter $character,
        ?int $userId,
        ?GameGuild $guild,
        int $now,
    ): void {
        $payload = json_encode([
            'houseId' => $house->external_id,
            'playerId' => $character->external_character_id,
            'accountId' => $character->external_account_id,
            'guildId' => $guild->external_id ?? '0',
            'ownershipRevision' => $house->ownership_revision ?? '0',
            'eventAt' => (string) $case->event_at,
            'protectedUntil' => $case->state === 'review' ? '0' : (string) $case->protected_until,
        ], JSON_THROW_ON_ERROR);
        GameBridgeOperation::query()->create([
            ...$house->only(['server_key', 'driver_key', 'driver_profile']),
            'id' => (string) Str::ulid(),
            'operation' => self::OPERATION,
            'user_id' => $userId,
            'payload' => $payload,
            'payload_hash' => hash('sha256', $payload),
            'expires_at' => $case->state === 'review' ? $now + 300 : min($now + 300, $case->protected_until),
        ]);
    }
}
