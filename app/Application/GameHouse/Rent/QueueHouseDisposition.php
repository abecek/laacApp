<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HousePossessionCase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use JsonException;
use Throwable;

/** The default disposition returns a confirmed private house directly to the primary market. */
/** @SuppressWarnings("PHPMD.StaticAccess") Laravel ULID factory. */
final readonly class QueueHouseDisposition implements HouseDisposition
{
    public const string OPERATION = 'house.repossess.v1';

    public const string GUILD_OPERATION = 'house.repossess.guild.v1';

    public const string GUILD_PREMIUM_OPERATION = 'house.repossess.guild.premium.v1';

    /**
     * Called under the house lock after the disposition policy has established an overdue case.
     *
     * @throws JsonException If the repossession command payload cannot be encoded.
     * @throws QueryException If the ownership, auction, bill or disposition cannot be read or written.
     * @throws Throwable If an Eloquent model lifecycle listener fails.
     */
    public function queue(
        GameHouse $house,
        HousePossessionCase $case,
        GameCharacter $character,
        ?int $userId,
    ): ?GameBridgeOperation {
        if ($house->activeAuction()->lockForUpdate()->first() !== null) {
            return null;
        }
        $bill = $house->activeRentBill()->lockForUpdate()->first();
        if ($bill?->pending_command_id !== null || $house->native_bid_end !== 0) {
            return null;
        }

        return $this->createCommand($house, $case, $character, $userId, self::OPERATION);
    }

    /**
     * Queue an explicitly approved guild rent disposition under the caller's house and bill locks.
     *
     * @throws JsonException If the repossession command payload cannot be encoded.
     * @throws QueryException If the bridge command or pending case cannot be persisted.
     * @throws Throwable If an Eloquent model lifecycle listener fails.
     */
    public function queueGuildRent(
        GameHouse $house,
        HousePossessionCase $case,
        GameCharacter $character,
        ?int $userId,
        string $guildId,
    ): GameBridgeOperation {
        return $this->createCommand($house, $case, $character, $userId, self::GUILD_OPERATION, ['guildId' => $guildId]);
    }

    /**
     * Queue an approved premium disposition using the same ownership and delivery journal.
     *
     * @throws JsonException If the repossession command payload cannot be encoded.
     * @throws QueryException If the bridge command or pending case cannot be persisted.
     * @throws Throwable If an Eloquent model lifecycle listener fails.
     */
    public function queueGuildPremium(
        GameHouse $house,
        HousePossessionCase $case,
        GameCharacter $character,
        ?int $userId,
        string $guildId,
    ): GameBridgeOperation {
        return $this->createCommand($house, $case, $character, $userId, self::GUILD_PREMIUM_OPERATION,
            ['guildId' => $guildId]);
    }

    /**
     * Persist immutable ownership and recipient expectations together with the pending case.
     *
     * @param  array<string, string>  $extraPayload
     *
     * @throws JsonException If the repossession command payload cannot be encoded.
     * @throws QueryException If the bridge command or pending case cannot be persisted.
     * @throws Throwable If a bridge command or possession case lifecycle listener fails.
     */
    private function createCommand(
        GameHouse $house,
        HousePossessionCase $case,
        GameCharacter $character,
        ?int $userId,
        string $operation,
        array $extraPayload = [],
    ): GameBridgeOperation {
        $payload = json_encode(['houseId' => $house->external_id, 'reason' => $case->reason,
            'playerId' => $character->external_character_id, 'accountId' => $character->external_account_id,
            'ownershipRevision' => $house->ownership_revision ?? '0', 'eventAt' => (string) $case->event_at,
            ...$extraPayload], JSON_THROW_ON_ERROR);
        $command = GameBridgeOperation::query()->create([
            ...$house->only(['server_key', 'driver_key', 'driver_profile']),
            'id' => (string) Str::ulid(), 'user_id' => $userId, 'operation' => $operation,
            'payload' => $payload, 'payload_hash' => hash('sha256', $payload), 'expires_at' => time() + 120,
        ]);
        $case->update(['state' => 'pending', 'bridge_operation_id' => $command->id]);

        return $command;
    }
}
