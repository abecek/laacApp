<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameGuild\GuildConfiguration;
use App\Models\GameGuild\GuildRecruitmentRequest;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

final class ExpireGuildRecruitment
{
    public function __construct(
        private SupersedeGuildRecruitment $recruitment,
        private GuildConfiguration $configuration,
    ) {}

    /**
     * Expiry only retires portal requests; no membership or invitation is removed from the engine implicitly.
     *
     * @throws QueryException If the bounded expiration update cannot be persisted.
     * @throws JsonEncodingException If a system closure audit cannot be serialized.
     * @throws PDOException If maintenance transactions cannot begin, commit or roll back.
     * @throws Throwable If a maintenance model/transaction listener fails.
     */
    public function run(): int
    {
        $ids = GuildRecruitmentRequest::query()->whereIn('state', ['pending', 'officer_review'])
            ->where('expires_at', '<=', now())->orderBy('id')->limit(250)->pluck('id');

        $expired = GuildRecruitmentRequest::query()->whereIn('id', $ids)
            ->whereIn('state', ['pending', 'officer_review'])->where('expires_at', '<=', now())
            ->update(['state' => 'expired', 'active_key' => null, 'decided_at' => now(), 'updated_at' => now()]);
        $scope = $this->configuration->scope();
        $this->recruitment->reconcile($scope, $this->recruitment->capture($scope), 'maintenance');

        return $expired;
    }
}
