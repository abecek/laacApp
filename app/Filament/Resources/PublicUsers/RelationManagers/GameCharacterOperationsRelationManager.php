<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Application\GameCharacter\Admin\ListCharacterOperations;
use App\Filament\Resources\GameCharacterOperations\GameCharacterOperationResource;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** @SuppressWarnings("PHPMD.StaticAccess") Reuse authorization and layout from the global journal. */
final class GameCharacterOperationsRelationManager extends RelationManager
{
    protected static string $relationship = 'gameCharacters';

    protected static ?string $title = 'Character Operations';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof User && is_a($pageClass, ViewPublicUser::class, true)
            && GameCharacterOperationResource::canViewAny();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    /** Read the account-scoped operation history through the same journal projection. */
    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();
        assert($owner instanceof User);

        return GameCharacterOperationResource::table($table)->relationship(null)
            ->query(fn () => app(ListCharacterOperations::class)->query($owner));
    }
}
