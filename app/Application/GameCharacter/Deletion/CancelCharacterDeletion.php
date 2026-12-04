<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Deletion;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\SynchronizeAccountCharacters;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameCharacterDeletion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class CancelCharacterDeletion
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private DatabaseManager $database,
        private ProcessCharacterDeletion $processor,
        private SynchronizeAccountCharacters $sync,
    ) {}

    /**
     * Record admin-only cancellation intent; restore only after the source confirms clearing our exact marker.
     *
     * @throws AuthorizationException If user-view or deletion-cancellation permission is missing.
     * @throws ValidationException If there is no cancellable request or purge has already begun.
     * @throws QueryException If the durable cancellation intent cannot be persisted.
     */
    public function cancel(AdminUser $actor, GameCharacter $character): bool
    {
        if (! $this->permissions->can($actor, AdminPermissionKey::PublicUsersView)
            || ! $this->permissions->can($actor, AdminPermissionKey::GameCharactersDeletionCancel)) {
            throw new AuthorizationException;
        }
        $request = $this->database->connection('app')->transaction(function () use ($actor, $character) {
            $request = GameCharacterDeletion::query()->where('active_character_id', $character->id)
                ->lockForUpdate()->first();
            if ($request === null || ! in_array($request->state, ['marking', 'pending', 'cancelling'], true)) {
                throw ValidationException::withMessages(['deletion' => 'Deletion can no longer be cancelled.']);
            }
            $request->update(['state' => 'cancelling', 'cancelled_by' => $actor->id, 'next_attempt_at' => null]);

            return $request;
        });
        $this->processor->process($request->id);
        $cancelled = $request->refresh()->state === 'cancelled';
        $link = UserGameAccountLink::query()->find($request->link_id);
        if ($cancelled && $link !== null) {
            try {
                $this->sync->synchronize($link);
            } catch (Throwable) {
                // Source restoration remains confirmed; a failed read never repeats or undoes the cancellation.
            }
        }

        return $cancelled;
    }
}
