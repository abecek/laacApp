<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use App\Models\GameHouse\HouseAuctionHold;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use JsonException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class QueueHouseAuctionCommand
{
    /**
     * Called inside the intent transaction; delivery occurs only after commit. Native payloads contain no SQL.
     *
     * @throws HouseAuctionException If guild-house acquisition has no current leader association.
     * @throws QueryException|JsonException If the immutable financial intent cannot be saved.
     * @throws Throwable If model events fail while recording the intent.
     */
    public function queue(HouseAuction $auction, HouseAuctionHold $hold, string $kind, int $amount): GameBridgeOperation
    {
        $house = $auction->house;
        $terms = $auction->terms;
        $type = (string) $terms['houseKind'];
        $guild = $hold->guild_external_id ?? '0';
        if ($type === 'guild_house' && $kind === 'reserve') {
            $guild = GameGuild::query()
                ->where($house->only(['server_key', 'driver_key', 'driver_profile']))
                ->whereNull('source_missing_at')
                ->whereNull('deleted_at')
                ->where('leader_id', $hold->external_character_id)
                ->value('external_id');
            if ($guild === null) {
                throw new HouseAuctionException('Only a current guild leader can bid on a guild house.');
            }
        }
        $payload = [
            'accountId' => $hold->external_account_id,
            'playerId' => $hold->external_character_id,
            'reservationId' => $hold->reservation_id,
            'amount' => (string) $amount,
            'houseId' => $house->external_id,
            'houseSize' => (string) $terms['houseSize'],
            'townId' => (string) $terms['townId'],
            'minimumLevel' => (string) $terms['minimumLevel'],
            'premiumRequired' => $terms['premiumRequired'] ? '1' : '0',
            'maximumPerCharacter' => (string) $terms['maximumPerCharacter'],
            'maximumPerAccount' => (string) $terms['maximumPerAccount'],
            'guildSharedLimit' => $terms['guildSharedLimit'] ? '1' : '0',
            'maximumGuildChar' => (string) $terms['maximumGuildChar'],
            'maximumGuildAccount' => (string) $terms['maximumGuildAccount'],
            'houseKind' => $type,
            'guildId' => (string) $guild,
            'auctionId' => (string) $auction->id,
        ];
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $operation = GameBridgeOperation::query()->create([
            ...$house->only(['server_key', 'driver_key', 'driver_profile']),
            'id' => (string) Str::ulid(),
            'user_id' => $hold->user_id,
            'operation' => 'house.'.$kind.'.v1',
            'payload' => $json,
            'payload_hash' => hash('sha256', $json),
            'expires_at' => $kind === 'reserve'
                ? min(time() + 60, $auction->ends_at->timestamp ?? PHP_INT_MAX) : time() + 300,
        ]);
        HouseAuctionAction::query()->create([
            'auction_id' => $auction->id,
            'hold_id' => $hold->id,
            'bridge_operation_id' => $operation->id,
            'kind' => $kind,
            'amount' => $amount,
        ]);
        if ($kind !== 'release') {
            $auction->update(['pending_command_id' => $operation->id]);
        }

        return $operation;
    }
}
