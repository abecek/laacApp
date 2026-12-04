<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameCharacters\Tables;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\Moderation\RequestCharacterTeleport;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Filament\Resources\GameBridgeOperations\GameBridgeOperationResource;
use App\Filament\Support\GameBridgeActionNotice;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") Filament factories and authorization. */
final class CharacterTeleportAction
{
    /** Use the same action in global and owner-scoped character tables. */
    public static function make(?User $owner = null): Action
    {
        return Action::make('teleportToTemple')
            ->label('Teleport to temple')
            ->requiresConfirmation()
            ->modalDescription(fn () => GameBridgeActionNotice::description(
                'Move the character to their town temple now, or on their next login.',
            ))
            ->visible(fn (GameCharacter $record): bool => app(RequestCharacterTeleport::class)->isEnabled()
                && ! $record->privileged && ! $record->deletion_pending && $record->source_missing_at === null
                && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameCharactersTeleport))
            ->action(function (GameCharacter $record) use ($owner): void {
                $actor = app(AdminPermissionChecker::class)->currentAdminUser();
                if ($actor === null) {
                    return;
                }

                try {
                    $command = app(RequestCharacterTeleport::class)->request($actor, $owner, $record);
                    self::notify($command);
                } catch (GameBridgeException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->title('Teleport could not be confirmed. Check the bridge journal.')
                        ->danger()->send();
                }
            });
    }

    /** Present a confirmed result or a link to the asynchronously processed command. */
    private static function notify(GameBridgeOperation $command): void
    {
        $notification = match ($command->result_code) {
            'teleported_online' => Notification::make()->title('Character moved to their temple.')->success(),
            'teleported_offline' => Notification::make()
                ->title('The character will enter at their temple on next login.')->success(),
            'character_changed', 'temple_unavailable', 'teleport_failed', 'expired', 'invalid_payload' => Notification::make()->title('The game declined the teleport.')->danger(),
            'runtime_interrupted' => Notification::make()
                ->title('Teleport could not be confirmed. Check the bridge journal.')->warning(),
            default => Notification::make()->title('Teleport queued; awaiting game confirmation.')->warning(),
        };
        if (GameBridgeOperationResource::canViewAny()) {
            $notification->actions([
                Action::make('viewCommand')->label('View bridge command')->url(
                    GameBridgeOperationResource::getUrl('index', ['search' => $command->id]),
                ),
            ]);
        }
        $notification->send();
    }
}
