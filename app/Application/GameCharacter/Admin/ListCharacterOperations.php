<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Admin;

use App\Application\GameBan\GameBanConfiguration;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Application\GameCharacter\Moderation\RequestCharacterTeleport;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;

/** @SuppressWarnings("PHPMD.StaticAccess") Start from the durable application journal. */
final readonly class ListCharacterOperations
{
    public const LABELS = [
        'character.kick.v1' => 'Kick from game',
        RequestCharacterTeleport::OPERATION => 'Teleport to temple',
        CharacterAccessHolds::RESTRICT => 'Require name change',
        CharacterAccessHolds::RENAME => 'Change character name',
    ];

    public function __construct(private GameBanConfiguration $configuration) {}

    /**
     * Show source receipts and retain completed operations after their hold or character changes.
     *
     * @return Builder<GameBridgeOperation>
     */
    public function query(?User $owner = null): Builder
    {
        $scope = $this->configuration->scope();
        $query = GameBridgeOperation::query()
            ->whereIn('game_bridge_operations.operation', array_keys(self::LABELS))
            ->whereNotNull('game_bridge_operations.payload->character_id')
            ->leftJoin('game_characters as target', function (JoinClause $join): void {
                $join->on('target.external_character_id', '=', 'game_bridge_operations.payload->character_id')
                    ->on('target.external_account_id', '=', 'game_bridge_operations.payload->account_id')
                    ->on('target.server_key', '=', 'game_bridge_operations.server_key')
                    ->on('target.driver_key', '=', 'game_bridge_operations.driver_key')
                    ->on('target.driver_profile', '=', 'game_bridge_operations.driver_profile');
            })
            ->leftJoin('game_character_kick_operations as kick', 'kick.bridge_operation_id', 'game_bridge_operations.id')
            ->leftJoin('character_access_holds as strike', 'strike.id', 'game_bridge_operations.payload->restriction_id')
            ->leftJoin('admin_users as striker', 'striker.id', 'strike.admin_id')
            ->leftJoin('admin_users as actor', 'actor.id', 'game_bridge_operations.payload->admin_id')
            ->select('game_bridge_operations.*', 'target.name as projected_character_name',
                'strike.player_reason', 'strike.audit_reason', 'kick.reason as kick_reason',
                'kick.admin_display_name', 'striker.nickname as strike_admin_name', 'actor.nickname as actor_name');

        foreach ($scope as $column => $value) {
            $query->where('game_bridge_operations.'.$column, $value);
        }
        if ($owner !== null) {
            $this->limitToOwner($query, $owner);
        }

        return $query;
    }

    /** Prefer the recorded public owner and resolve older global commands through a verified link only. */
    private function limitToOwner(Builder $query, User $owner): void
    {
        $query->where(function (Builder $query) use ($owner): void {
            $query->where('game_bridge_operations.user_id', $owner->id)
                ->orWhere(function (Builder $query) use ($owner): void {
                    $query->whereNull('game_bridge_operations.user_id')
                        ->whereExists(function (QueryBuilder $link) use ($owner): void {
                            $link->selectRaw('1')->from('user_game_account_links as owner_link')
                                ->where('owner_link.user_id', $owner->id)
                                ->where('owner_link.status', GameAccountLinkStatus::Active->value)
                                ->whereColumn('owner_link.server_key', 'game_bridge_operations.server_key')
                                ->whereColumn('owner_link.driver_key', 'game_bridge_operations.driver_key')
                                ->whereColumn('owner_link.driver_profile', 'game_bridge_operations.driver_profile')
                                ->whereColumn('owner_link.external_account_id', 'game_bridge_operations.payload->account_id');
                        });
                });
        });
    }
}
