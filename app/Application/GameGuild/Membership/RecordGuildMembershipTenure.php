<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Membership;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameGuild\Contracts\GameGuildLifecycleReaderInterface;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildRecruitmentRequest;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

final readonly class RecordGuildMembershipTenure
{
    public function __construct(private ResolveActiveGameDriver $drivers) {}

    /**
     * Only an acknowledged source join establishes reliable tenure. Never backfill old/imported membership dates.
     *
     * @throws GameDriverOperationException If the source profile cannot initialize.
     * @throws QueryException If acknowledged time or local membership cannot be persisted.
     * @throws InvalidArgumentException If source configuration is invalid.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     */
    public function record(GameBridgeOperation $operation, GuildRecruitmentRequest $request): void
    {
        $driver = $this->drivers->resolve();
        if (! $driver instanceof GameGuildLifecycleReaderInterface) {
            return;
        }
        $timestamp = $driver->readGuildJoinTime($operation->id, $operation->payload_hash);
        if ($timestamp === null) {
            return;
        }
        $guild = GameGuild::query()->findOrFail($request->guild_id);
        GameGuildMembership::query()->where($operation->only(['server_key', 'driver_key', 'driver_profile']))
            ->where('guild_id', $guild->external_id)->where('character_id', $request->character_id)
            ->whereNull('source_missing_at')->whereNull('joined_at')->update(['joined_at' => $timestamp,
                'joined_provenance' => 'bridge_acknowledgement', 'joined_guild_birth' => $guild->source_created_at]);
    }
}
