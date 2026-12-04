<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameCharacters\Tables;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\Moderation\RequestGameCharacterKick;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Filament\Support\GameBridgeActionNotice;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Livewire\Component;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class CharacterKickActions
{
    /** @return list<Action> Share single-character controls, optionally constrained to a selected public user. */
    public static function make(?User $owner = null): array
    {
        return [Action::make('kickFromGame')->label('Kick from game')->icon('heroicon-o-arrow-right-start-on-rectangle')
            ->color('warning')->requiresConfirmation()
            ->modalHeading(fn (GameCharacter $record): string => 'Kick '.$record->name.' from game')
            ->modalDescription(fn () => GameBridgeActionNotice::description(
                'Disconnect this character now, without teleporting or banning the account.',
            ))
            ->schema([Textarea::make('reason')->required()->maxLength(255)])
            ->visible(fn (GameCharacter $record): bool => config('game-bridge.character_kick_enabled') === true
                && ! $record->privileged && $record->source_missing_at === null
                && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameCharactersKick))
            ->action(function (GameCharacter $record, array $data, Component $livewire) use ($owner): void {
                $actor = app(AdminPermissionChecker::class)->currentAdminUser();
                if ($actor === null) {
                    return;
                }
                try {
                    $command = app(RequestGameCharacterKick::class)
                        ->request($actor, $owner, $record, (string) $data['reason']);
                    $livewire->dispatch('character-kick-requested', commandId: $command->id);
                    Notification::make()->title('Kick queued; awaiting game confirmation')->warning()->send();
                } catch (GameBridgeException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->title('Kick could not be confirmed. Check the bridge journal.')
                        ->danger()->send();
                }
            })];
    }
}
