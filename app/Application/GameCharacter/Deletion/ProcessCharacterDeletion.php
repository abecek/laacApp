<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Deletion;

use App\Application\GameDriver\Contracts\GameCharacterDeletionInterface;
use App\Application\GameDriver\Data\CharacterDeletionTarget;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\GameSyncLock;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameCharacter\CharacterDeletionAction;
use App\Domain\GameCharacter\CharacterDeletionBlockedException;
use App\Domain\GameCharacter\CharacterDeletionRejectedException;
use App\Domain\GameDriver\GameSyncDataset;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameCharacterDeletion;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class ProcessCharacterDeletion
{
    public function __construct(
        private DatabaseManager $database,
        private GameSyncLock $locks,
        private ResolveActiveGameDriver $drivers,
        private GameDriverConfiguration $scope,
    ) {}

    /**
     * Serialize with sync, keep source intents durable and confirm outcomes before publishing or mailing success.
     *
     * @throws QueryException If recording the sanitized retry state itself fails.
     * @throws ModelNotFoundException If the durable request disappeared during processing.
     */
    public function process(int $id): void
    {
        $lock = $this->locks->acquire(GameSyncDataset::Characters);
        if ($lock === null) {
            return;
        }
        try {
            $this->prepare($id);
            $this->execute($id);
        } catch (CharacterDeletionBlockedException $exception) {
            $this->retry($id, $exception->getMessage(), 'blocked');
        } catch (CharacterDeletionRejectedException $exception) {
            $this->retry($id, $exception->getMessage(), 'rejected');
        } catch (Throwable) {
            $this->retry($id, 'Source or local confirmation unavailable; verification will be retried.', 'unknown');
        } finally {
            $lock->release();
        }
    }

    /**
     * Commit the noncancellable purge intent before making any irreversible source call.
     *
     * @throws QueryException If the intent cannot be persisted.
     * @throws ModelNotFoundException If the durable request does not exist.
     */
    private function prepare(int $id): void
    {
        $this->database->connection('app')->transaction(function () use ($id): void {
            $request = GameCharacterDeletion::query()->lockForUpdate()->findOrFail($id);
            if ($request->state === 'pending' && $request->due_at->lessThanOrEqualTo(now('UTC'))) {
                $request->update(['state' => 'purging']);
            }
            if (in_array($request->state, ['marking', 'cancelling', 'purging'], true)) {
                $request->increment('attempts');
            }
        });
    }

    /**
     * Recheck ownership under local locks, then confirm the exact source transition.
     *
     * @throws RuntimeException If ownership/source state is not safe or the source cannot confirm its write.
     * @throws QueryException If local intent publication cannot complete.
     * @throws ModelNotFoundException If the durable request disappeared.
     */
    private function execute(int $id): void
    {
        $this->database->connection('app')->transaction(function () use ($id): void {
            $user = User::query()->where('id', GameCharacterDeletion::query()->select('user_id')->whereKey($id))
                ->lockForUpdate()->first();
            $request = GameCharacterDeletion::query()->lockForUpdate()->findOrFail($id);
            $action = match ($request->state) {
                'marking' => CharacterDeletionAction::Mark,
                'cancelling' => CharacterDeletionAction::Cancel,
                'purging' => CharacterDeletionAction::Purge,
                default => null,
            };
            if ($action === null) {
                return;
            }
            $this->assertOwnership($request, $user);
            assert($user instanceof User);
            $driver = $this->drivers->resolve();
            if (! $driver instanceof GameCharacterDeletionInterface
                || $driver->descriptor()->key !== $request->driver_key
                || $driver->descriptor()->profile !== $request->driver_profile) {
                throw new RuntimeException('Deletion driver is unavailable.');
            }
            $target = new CharacterDeletionTarget($request->external_account_id, $user->nickname,
                $user->email, $request->external_character_id, $request->character_name,
                $request->marker, $request->source_fingerprint);
            $driver->changeCharacterDeletion($target, $action);
            $this->publish($request, $action, $user->email);
        });
    }

    /**
     * Never follow changed identities, transferred links or a differently configured source into a write.
     *
     * @throws RuntimeException If the private source identity boundary changed.
     * @throws QueryException If the current ownership link cannot be inspected.
     */
    private function assertOwnership(GameCharacterDeletion $request, ?User $user): void
    {
        $link = UserGameAccountLink::query()->find($request->link_id);
        if ($user === null || $link?->status !== GameAccountLinkStatus::Active || $link->user_id !== $user->id
            || $user->email_verified_at === null || $user->status === PublicUserStatus::Deleted
            || $this->scope->serverKey() !== $request->server_key
        ) {
            throw new RuntimeException('Deletion ownership boundary changed; operator verification required.');
        }
        foreach (['server_key', 'driver_key', 'driver_profile', 'external_account_id'] as $column) {
            if ($link->getAttribute($column) !== $request->getAttribute($column)) {
                throw new RuntimeException('Deletion source link changed; operator verification required.');
            }
        }
    }

    /**
     * Record source confirmation and its mail intent atomically; retain the durable deletion tombstone.
     *
     * @throws QueryException If the app projection or durable notification intent cannot be updated.
     */
    private function publish(GameCharacterDeletion $request, CharacterDeletionAction $action, string $recipient): void
    {
        $characters = GameCharacter::query()->where('server_key', $request->server_key)
            ->where('driver_key', $request->driver_key)->where('driver_profile', $request->driver_profile)
            ->where('external_character_id', $request->external_character_id);
        if ($action === CharacterDeletionAction::Cancel) {
            $characters->update(['deletion_pending' => false]);
            $request->update(['state' => 'cancelled', 'active_character_id' => null,
                'cancelled_at' => now('UTC'), 'last_error' => null]);
            $this->recordNotification($request, 'cancelled', $recipient);

            return;
        }
        $event = $action === CharacterDeletionAction::Mark ? 'scheduled' : 'completed';
        if ($action === CharacterDeletionAction::Purge) {
            $this->database->connection('app')->table('game_online_characters')
                ->where('server_key', $request->server_key)
                ->where('external_character_id', $request->external_character_id)->delete();
            $characters->delete();
        }
        $request->update(['state' => $action === CharacterDeletionAction::Mark ? 'pending' : 'completed',
            'active_character_id' => $action === CharacterDeletionAction::Mark ? $request->active_character_id : null,
            'completed_at' => $action === CharacterDeletionAction::Purge ? now('UTC') : null,
            'last_error' => null, 'next_attempt_at' => null]);
        $this->recordNotification($request, $event, $recipient);
    }

    /**
     * Persist one mail intent per confirmed transition within the caller's publication transaction.
     *
     * @throws QueryException If the durable notification cannot be recorded.
     */
    private function recordNotification(GameCharacterDeletion $request, string $event, string $recipient): void
    {
        $this->database->connection('app')->table('game_character_deletion_notifications')->insertOrIgnore([
            'deletion_id' => $request->id, 'event' => $event, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            'recipient_email' => $recipient,
        ]);
    }

    /**
     * Back off blocked requests so one bad source dependency cannot starve an entire batch.
     *
     * @throws QueryException If the retry state cannot be recorded.
     * @throws ModelNotFoundException If the durable request disappeared.
     */
    private function retry(int $id, string $message, string $failure): void
    {
        $this->database->connection('app')->transaction(function () use ($id, $message, $failure): void {
            $request = GameCharacterDeletion::query()->lockForUpdate()->findOrFail($id);
            if ($request->state === 'marking' && $failure !== 'unknown' && $request->attempts === 1) {
                GameCharacter::query()->whereKey($request->character_id)->update(['deletion_pending' => false]);
                $request->state = 'failed';
                $request->active_character_id = null;
            }
            if ($request->state === 'purging' && $failure === 'blocked') {
                // A known guard rejection confirmed the marked row still exists; support may cancel again.
                $request->state = 'pending';
            }
            $request->fill(['last_error' => $message, 'next_attempt_at' => now('UTC')->addMinutes(5)])->save();
        });
    }
}
