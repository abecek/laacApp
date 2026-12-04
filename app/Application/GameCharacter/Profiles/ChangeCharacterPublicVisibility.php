<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Profiles;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\Deletion\CharacterDeletionGuard;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Throwable;

final readonly class ChangeCharacterPublicVisibility
{
    public function __construct(private AdminPermissionChecker $permissions, private DatabaseManager $database,
        private CharacterDeletionGuard $deletions) {}

    /**
     * Persist an explicit operator override and audit atomically; source flags and TFS are never edited.
     *
     * @throws AuthorizationException If the acting administrator cannot manage visibility.
     * @throws QueryException|Throwable If the local update or audit cannot be committed.
     */
    public function change(AdminUser $actor, GameCharacter $character, bool $visible): bool
    {
        if (! $this->permissions->can($actor, AdminPermissionKey::GameCharactersVisibilityManage)
            || ! $this->permissions->can($actor, AdminPermissionKey::PublicUsersView)) {
            throw new AuthorizationException;
        }

        return $this->database->connection('app')->transaction(function () use ($actor, $character, $visible): bool {
            $character = GameCharacter::query()->lockForUpdate()->findOrFail($character->id);
            if ($this->deletions->blocks($character)) {
                throw new AuthorizationException('Character deletion is in progress.');
            }
            GameCharacter::query()->whereKey($character->id)->update([
                'public_visible' => $visible, 'public_visibility_initialized' => true,
            ]);
            $this->database->connection('app')->table('game_character_visibility_audit')->insert([
                'character_id' => $character->id, 'admin_id' => $actor->id,
                'public_visible' => $visible, 'created_at' => now('UTC'),
            ]);

            return $visible;
        });
    }
}
