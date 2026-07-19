<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\SeoPageCatalog;
use App\Domain\Auth\AdminPermissionKey;
use Filament\Pages\Page;
use UnitEnum;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class SeoCatalog extends Page
{
    protected string $view = 'filament.pages.seo-catalog';

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'SEO Catalog';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ContentSeoView);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'seoPages' => iterator_to_array(app(SeoPageCatalog::class)->indexablePages()),
        ];
    }
}
