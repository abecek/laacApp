<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameCharacters\Tables;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\Images\ManageCharacterImages;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\GameDriver\GameCharacter;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class CharacterImageActions
{
    /** @return list<Action> Shared moderation controls; the application service independently enforces ACL. */
    public static function make(): array
    {
        $actions = [];
        foreach (['avatar' => 'Remove avatar', 'background' => 'Remove background'] as $kind => $label) {
            $actions[] = Action::make('remove'.ucfirst($kind))->label($label)->color('danger')->requiresConfirmation()
                ->visible(fn (GameCharacter $record): bool => $record->profileImages->firstWhere('kind', $kind) !== null
                    && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameCharactersImagesManage))
                ->action(function (GameCharacter $record) use ($kind): void {
                    $actor = Filament::auth()->user();
                    assert($actor instanceof AdminUser);
                    app(ManageCharacterImages::class)->removeAsAdmin($actor, $record, $kind);
                    Notification::make()->title('Image removed')->success()->send();
                });
        }

        return $actions;
    }
}
