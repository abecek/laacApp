<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Domain\GameBan\GameBanAction;
use App\Models\GameBan\GameAccountBanHistory;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\GameBan\GameBanHistoryEntry;
use Illuminate\Database\Eloquent\Builder;

final readonly class ListGameBanHistory
{
    public function __construct(private GameBanConfiguration $configuration) {}

    /**
     * Keep local audit IDs stable; negative imported IDs avoid collisions without fabricating journal operations.
     *
     * @return Builder<GameBanHistoryEntry>
     */
    public function forUser(int $userId): Builder
    {
        $scope = $this->configuration->scope();
        $ended = GameAccountBanHistory::query()->selectRaw('MAX(ended_at)')
            ->whereColumn('operation_id', 'game_account_ban_operations.id');
        $started = GameAccountBanHistory::query()->selectRaw('MIN(banned_at)')
            ->whereColumn('operation_id', 'game_account_ban_operations.id');
        $local = GameAccountBanOperation::query()->where($scope)->where('user_id', $userId)
            ->where('action', GameBanAction::Impose)->where('state', 'completed')
            ->selectRaw("id, user_id, id AS operation_id, created_at, after_expires_at, change_reason,
                admin_display_name, 'LAAC' AS source")
            ->selectSub($ended, 'ended_at')
            ->selectRaw('COALESCE(game_account_ban_operations.banned_at, ('.$started->toSql().')) AS banned_at',
                $started->getBindings());
        $external = GameAccountBanHistory::query()->where($scope)->where('user_id', $userId)
            ->whereNull('operation_id')->selectRaw("-id AS id, user_id, NULL AS operation_id,
                observed_at AS created_at, NULL AS after_expires_at, reason AS change_reason,
                moderator_name AS admin_display_name, 'TFS' AS source, ended_at, banned_at");

        return GameBanHistoryEntry::query()->fromSub($local->unionAll($external)->toBase(), 'ban_history_entries')
            ->with('operation.admin');
    }
}
