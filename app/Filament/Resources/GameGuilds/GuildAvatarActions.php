<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds;

use App\Application\GameGuild\Avatars\ManageGuildAvatar;
use App\Models\AdminUser;
use App\Models\GameGuild\GameGuild;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class GuildAvatarActions
{
    /** Keep admin upload/removal on the same private raster-validation path as the leader form.
     * @return list<Action>
     */
    public static function make(): array
    {
        return [Action::make('setAvatar')->label('Set avatar')
            ->visible(fn (GameGuild $record): bool => GameGuildResource::canEdit($record))
            ->schema([FileUpload::make('upload')->required()->storeFiles(false)
                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                ->maxSize(app(ManageGuildAvatar::class)->policy()->maxBytes / 1024)])
            ->action(function (GameGuild $record, array $data): void {
                $actor = Filament::auth()->user();
                assert($actor instanceof AdminUser);
                $file = $data['upload'];
                abort_unless($file instanceof UploadedFile, 422);
                app(ManageGuildAvatar::class)->change($actor, $record, $file);
            }),
            Action::make('removeAvatar')->label('Remove avatar')->color('danger')->requiresConfirmation()
                ->visible(fn (GameGuild $record): bool => $record->avatar_path !== null
                    && GameGuildResource::canEdit($record))
                ->action(function (GameGuild $record): void {
                    $actor = Filament::auth()->user();
                    assert($actor instanceof AdminUser);
                    app(ManageGuildAvatar::class)->change($actor, $record, null);
                }),
        ];
    }
}
