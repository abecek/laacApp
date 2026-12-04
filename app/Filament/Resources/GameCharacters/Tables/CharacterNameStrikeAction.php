<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameCharacters\Tables;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Filament\Support\GameBridgeActionNotice;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;

/** @SuppressWarnings("PHPMD.StaticAccess") Filament action and notification factories. */
final class CharacterNameStrikeAction
{
    public static function make(?User $owner = null): Action
    {
        return Action::make('requireCharacterNameChange')->label('Require name change')->requiresConfirmation()
            ->modalDescription(fn () => GameBridgeActionNotice::description())
            ->schema([
                Textarea::make('reason')->label('Reason shown to the player')->required()->maxLength(1000),
                Textarea::make('audit_reason')->label('Internal note')->maxLength(1000),
            ])
            ->visible(fn (GameCharacter $record): bool => config('game-bridge.character_name_strike_enabled') === true
                && ! $record->privileged && ! $record->deletion_pending && $record->source_missing_at === null
                && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameCharactersRequireRename))
            ->action(function (GameCharacter $record, array $data) use ($owner): void {
                $admin = app(AdminPermissionChecker::class)->currentAdminUser();
                abort_if($admin === null, 403);
                try {
                    app(CharacterAccessHolds::class)->strike(
                        $admin,
                        $owner,
                        $record,
                        (string) $data['reason'],
                        (string) ($data['audit_reason'] ?? ''),
                    );
                    Notification::make()->title('Character name restriction submitted.')->success()->send();
                } catch (GameBridgeException $exception) {
                    Notification::make()->title($exception->getMessage())->warning()->send();
                }
            });
    }
}
