<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\GameGuild\War\Data\GuildWarStakeContextData;
use App\Models\GameGuild\GuildWarAgreement;
use App\Models\GameGuild\GuildWarEvent;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class GuildWarJournal
{
    /**
     * Append immutable context with the transition in the caller's local transaction.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws QueryException If audit persistence fails.
     * @throws JsonEncodingException If event data cannot be encoded.
     * @throws Throwable If model listeners fail; the caller rolls back its transaction.
     */
    public function record(GuildWarAgreement $war, string $action, ?int $userId = null,
        ?int $adminId = null, array $data = []): void
    {
        GuildWarEvent::query()->create(['agreement_id' => $war->id, 'user_id' => $userId,
            'admin_id' => $adminId, 'action' => $action,
            'data' => ['state' => $war->state, 'terms' => $war->terms,
                'identities' => $war->identities, ...$data]]);
    }

    /** Stable keys identify committed agreement stages; a future durable escrow coordinator owns source receipts. */
    public function stakeContext(GuildWarAgreement $war, string $action): GuildWarStakeContextData
    {
        return new GuildWarStakeContextData($war->id, 'guild-war:'.$war->id.':'.$action,
            $war->identities, $war->terms);
    }
}
