<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Models\GameGuild\GuildRecruitmentRequest;
use Illuminate\Database\QueryException;

final class ExpireGuildRecruitment
{
    /**
     * Expiry only retires portal requests; no membership or invitation is removed from the engine implicitly.
     *
     * @throws QueryException If the bounded expiration update cannot be persisted.
     */
    public function run(): int
    {
        $ids = GuildRecruitmentRequest::query()->whereIn('state', ['pending', 'officer_review'])
            ->where('expires_at', '<=', now())->orderBy('id')->limit(250)->pluck('id');

        return GuildRecruitmentRequest::query()->whereIn('id', $ids)
            ->whereIn('state', ['pending', 'officer_review'])->where('expires_at', '<=', now())
            ->update(['state' => 'expired', 'active_key' => null, 'decided_at' => now(), 'updated_at' => now()]);
    }
}
