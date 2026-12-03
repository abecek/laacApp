<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Resources\ShopOrders\ShopOrderResource;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ShopOrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'shopOrders';

    protected static ?string $relatedResource = ShopOrderResource::class;

    /** Require the same access when the relation is loaded directly. */
    public function mount(): void
    {
        abort_unless(self::canViewForRecord($this->getOwnerRecord(), $this->pageClass ?? self::class), 403);

        parent::mount();
    }

    /** The relationship already scopes the table to the account in view. */
    public function table(Table $table): Table
    {
        $table->getFilter('user_id')?->hidden();

        return $table;
    }

    /** @SuppressWarnings("PHPMD.UnusedFormalParameter") */
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Shop Orders');
    }

    /** Shop order access is separate from permission to view a public account. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof User
            && is_a($pageClass, ViewPublicUser::class, true)
            && PublicUserResource::canView($ownerRecord)
            && ShopOrderResource::canViewAny();
    }
}
