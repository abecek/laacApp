<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameBan\GameAccountBan;
use App\Models\GameBan\GameAccountBanControl;
use Illuminate\Database\Eloquent\Builder;

final readonly class ListGameAccountBans
{
    public function __construct(private GameBanConfiguration $configuration) {}

    /**
     * Include current local ownership without requiring one, so external bans remain visible to operators.
     *
     * @return Builder<GameAccountBan>
     */
    public function query(): Builder
    {
        $links = UserGameAccountLink::query()
            ->where('user_game_account_links.server_key', $this->configuration->scope()['server_key'])
            ->where('user_game_account_links.driver_key', $this->configuration->scope()['driver_key'])
            ->where('user_game_account_links.driver_profile', $this->configuration->scope()['driver_profile'])
            ->where('user_game_account_links.status', GameAccountLinkStatus::Active)
            ->whereColumn('user_game_account_links.external_account_id', 'game_account_bans.external_account_id')
            ->limit(1);
        // Only an exact source-row match may replace the technical TFS issuer with the actual LAAC actor.
        $issuer = GameAccountBanControl::query()->where($this->configuration->scope())->where('origin', 'laac')
            ->whereColumn('external_account_id', 'game_account_bans.external_account_id')
            ->whereColumn('source_fingerprint', 'game_account_bans.source_fingerprint')
            ->select('moderator_name')->limit(1);

        return GameAccountBan::query()->where($this->configuration->scope())->select('game_account_bans.*')
            ->selectSub($issuer, 'laac_moderator_name')
            ->selectSub((clone $issuer)->select('imposition_operation_id'), 'laac_imposition_operation_id')
            ->selectSub((clone $links)->select('user_id'), 'portal_user_id')
            ->selectSub((clone $links)->join('users', 'users.id', '=', 'user_game_account_links.user_id')
                ->select('users.nickname'), 'portal_nickname')->with('laacImposition.admin');
    }
}
