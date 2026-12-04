<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Creation;

use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildOperation;
use Illuminate\Database\QueryException;
use Throwable;

final readonly class PublishCreatedGuildDescriptions
{
    /**
     * Bind confirmed creation metadata once, inside the caller's projection transaction and source-scope lock.
     * Scheduled syncs recover publication failures without replaying source creation or overwriting later edits.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws QueryException If local guild/intent updates cannot be persisted.
     * @throws Throwable If a guild/operation model listener fails during local publication.
     */
    public function publish(array $scope): void
    {
        $operations = GuildOperation::query()->where($scope)->where('action', 'create')
            ->where('state', 'game_committed')->whereNull('guild_id')
            ->whereNotNull('payload->external_guild_id')->lockForUpdate()->lazyById(100);
        foreach ($operations as $operation) {
            $guild = GameGuild::query()->where($scope)->where('external_id', $operation->payload['external_guild_id'])
                ->where('source_created_at', $operation->payload['created_at'])->whereNull('source_missing_at')
                ->lockForUpdate()->first();
            if ($guild === null) {
                continue;
            }
            $descriptions = array_intersect_key(
                $operation->payload, ['description' => true, 'short_description' => true],
            );
            if ($descriptions !== []) {
                $guild->update($descriptions);
            }
            $operation->update(['guild_id' => $guild->id]);
        }
    }
}
