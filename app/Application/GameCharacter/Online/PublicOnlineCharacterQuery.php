<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Online;

use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

final readonly class PublicOnlineCharacterQuery
{
    public function __construct(private PublicCharacterEligibility $eligibility) {}

    /**
     * Share online visibility rules between current reads and historical sampling.
     *
     * @return Builder<GameCharacter>
     */
    public function forRun(string $serverKey, string $driverKey, string $profile, int $runId): Builder
    {
        return $this->eligibility->queryForServer($serverKey)
            ->join('game_online_characters as online', function (JoinClause $join): void {
                $join->on('online.server_key', '=', 'game_characters.server_key')
                    ->on('online.external_character_id', '=', 'game_characters.external_character_id');
            })
            ->where('game_characters.driver_key', $driverKey)
            ->where('game_characters.driver_profile', $profile)
            ->where('online.last_sync_run_id', $runId)
            ->where('online.visible', true)
            ->where('online.privileged', false);
    }
}
