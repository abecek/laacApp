<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Deletion;

use App\Application\GameCharacter\Notifications\CharacterDeletionNotification;
use App\Domain\Auth\PublicUserStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacterDeletion;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final readonly class DeliverCharacterDeletionNotification
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * Revalidate the private recipient and serialize each event; failures retain the durable mail intent.
     *
     * @throws QueryException If recipient validation or outbox state cannot be read/committed.
     * @throws TransportExceptionInterface If SMTP cannot confirm delivery; the queue may retry the same event.
     */
    public function deliver(int $id): void
    {
        $this->database->connection('app')->transaction(function () use ($id): void {
            $reference = $this->database->connection('app')->table('game_character_deletion_notifications')
                ->where('id', $id)->first();
            if ($reference === null) {
                return;
            }
            // Preserve publication's user -> request -> outbox lock order and serialize address changes.
            $user = User::query()->where('id', GameCharacterDeletion::query()->select('user_id')
                ->whereKey($reference->deletion_id))->lockForUpdate()->first();
            $request = GameCharacterDeletion::query()->lockForUpdate()->find($reference->deletion_id);
            $event = $this->database->connection('app')->table('game_character_deletion_notifications')
                ->where('id', $id)->lockForUpdate()->first();
            if ($event === null || $event->sent_at !== null || $event->discarded_at !== null) {
                return;
            }
            $link = $request === null ? null : UserGameAccountLink::query()->find($request->link_id);
            if (! $this->eligible($request, $user, $link, $event->event, $event->recipient_email)) {
                $this->database->connection('app')->table('game_character_deletion_notifications')
                    ->where('id', $id)->update(['discarded_at' => now('UTC')]);

                return;
            }
            $user->notify(new CharacterDeletionNotification($request, $event->event));
            $this->database->connection('app')->table('game_character_deletion_notifications')
                ->where('id', $id)->update(['sent_at' => now('UTC')]);
        });
    }

    /** Do not disclose a deleted character name to a changed address or transferred source link. */
    private function eligible(?GameCharacterDeletion $request, ?User $user, ?UserGameAccountLink $link,
        string $event, string $recipient): bool
    {
        if ($request === null || $user === null || $link === null || $link->user_id !== $user->id
            || $user->status === PublicUserStatus::Deleted || $user->email_verified_at === null
            || $user->email !== $recipient) {
            return false;
        }

        $validState = match ($event) {
            'scheduled' => in_array($request->state, ['pending', 'cancelling', 'purging', 'completed'], true),
            'completed' => $request->state === 'completed',
            'cancelled' => $request->state === 'cancelled',
            default => false,
        };

        return $validState && $this->sameSource($request, $link);
    }

    /** Compare the complete private source scope, not just an external account ID. */
    private function sameSource(GameCharacterDeletion $request, UserGameAccountLink $link): bool
    {
        foreach (['server_key', 'driver_key', 'driver_profile', 'external_account_id'] as $column) {
            if ($link->getAttribute($column) !== $request->getAttribute($column)) {
                return false;
            }
        }

        return true;
    }
}
