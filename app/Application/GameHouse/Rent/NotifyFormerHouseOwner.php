<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Records former-owner and scoped guild notices.
 */
final readonly class NotifyFormerHouseOwner
{
    public function __construct(
        private HouseRentConfiguration $configuration,
        private HouseNoticeRecipients $recipients,
        private RecordHouseRentMail $mail,
    ) {}

    /**
     * Notify the former owner and the guild's officers once the release is confirmed.
     *
     * @throws QueryException If the recipients cannot be read or mail cannot be recorded.
     * @throws JsonEncodingException If the mail payload cannot be encoded.
     * @throws Throwable If a retrieval listener or outbox listener fails.
     */
    public function queueRentNotice(GameHouse $house, GameBridgeOperation $command): void
    {
        if (! $this->configuration->isMailEnabled()) {
            return;
        }
        $payload = json_decode($command->payload, true);
        $recipient = $this->getConfirmedRecipientIdentity($payload, $command->result_payload['playerId'] ?? null);
        if ($recipient === null) {
            return;
        }
        [$accountId, $playerId] = $recipient;
        $scope = $house->only(['server_key', 'driver_key', 'driver_profile']);
        $owner = $this->recipients->getVerifiedOwner($command->user_id, $scope, $accountId);
        $reasons = [
            QueueHouseDisposition::GUILD_PREMIUM_OPERATION => AdvanceGuildHousePremium::REASON,
            QueueHouseDisposition::GUILD_OPERATION => 'guild_rent',
        ];
        $reason = $reasons[$command->operation] ?? 'rent';
        if ($owner !== null) {
            $characterName = GameCharacter::query()->where($scope)->where('external_character_id', $playerId)
                ->where('external_account_id', $accountId)->value('name');
            $label = is_string($characterName) ? $house->name.' ('.$characterName.')' : $house->name;
            $this->mail->record('repossession:'.$command->id, $owner, [
                'kind' => 'repossession',
                'label' => $label,
                'reason' => $reason,
                'itemRecipientId' => null,
            ]);
        }
        $guildId = $payload['guildId'] ?? null;
        if ($reason !== 'rent' && is_string($guildId)) {
            $this->queueOfficerNotices($house, $command, $guildId, $reason, $owner?->id);
        }
    }

    /**
     * Match the receipt to the account and character that owned the released house.
     *
     * @return array{string, string}|null
     */
    private function getConfirmedRecipientIdentity(mixed $payload, mixed $playerId): ?array
    {
        $accountId = $payload['accountId'] ?? null;
        if (! is_string($accountId) || ! is_string($playerId) || $playerId !== ($payload['playerId'] ?? null)) {
            return null;
        }

        return [$accountId, $playerId];
    }

    /**
     * Recover the source guild from the immutable command because the house is now unowned.
     *
     * @throws QueryException If guild officers cannot be read or mail cannot be recorded.
     * @throws JsonEncodingException If the mail payload cannot be encoded.
     * @throws Throwable If a retrieval listener or outbox listener fails.
     */
    private function queueOfficerNotices(
        GameHouse $house,
        GameBridgeOperation $command,
        string $guildId,
        string $reason,
        ?int $ownerUserId,
    ): void {
        $guild = GameGuild::query()->where($house->only(['server_key', 'driver_key', 'driver_profile']))
            ->where('external_id', $guildId)->where('source_created_at', '<=', $command->created_at->timestamp)
            ->whereNull('source_missing_at')->whereNull('deleted_at')->first();
        if ($guild === null) {
            return;
        }
        foreach ($this->recipients->guildOfficers($guild) as $officer) {
            if ($officer->id !== $ownerUserId) {
                $this->mail->record('repossession:'.$command->id, $officer, [
                    'kind' => 'repossession',
                    'label' => $house->name,
                    'reason' => $reason,
                    'itemRecipientId' => $command->user_id ?? 0,
                ]);
            }
        }
    }
}
