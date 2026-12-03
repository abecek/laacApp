<?php

declare(strict_types=1);

namespace App\Filament\Resources\ShopProducts;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\ItemShop\ShopCatalogArchive;
use App\Models\ItemShop\ShopProduct;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ShopCatalogActions
{
    public static function export(string $action = 'exportCatalog'): Action
    {
        return Action::make($action)
            ->label($action === 'exportProduct' ? 'Export product' : 'Export catalog')
            ->action(function (?ShopProduct $record = null): BinaryFileResponse {
                abort_unless(ShopProductResource::canViewAny(), 403);
                $products = $record === null ? ShopProduct::query()->orderBy('sku')->cursor() : [$record];
                $path = app(ShopCatalogArchive::class)->export($products);

                return response()->download($path, 'laac-shop-'.($record === null ? 'catalog' : $record->sku).'.zip')
                    ->deleteFileAfterSend();
            });
    }

    public static function import(): Action
    {
        return Action::make('importCatalog')->label('Import catalog')->modalSubmitActionLabel('Apply catalog changes')
            ->schema([
                FileUpload::make('archive')->label('Catalog ZIP')->required()->maxSize(20_480)
                    ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])
                    ->storeFiles(false)->live(),
                Placeholder::make('changes')->label('Catalog changes')
                    ->content(fn (Get $get): string => self::preview($get('archive'))),
            ])
            ->action(function (array $data): void {
                abort_unless(ShopProductResource::canViewAny(), 403);
                $admin = app(AdminPermissionChecker::class)->currentAdminUser();
                $file = self::getFile($data['archive'] ?? null);
                abort_unless($admin !== null && $file !== null, 422);
                app(ShopCatalogArchive::class)->import($admin, $file->getRealPath());
            })->successNotificationTitle('Shop catalog imported');
    }

    private static function preview(mixed $value): string
    {
        $file = self::getFile($value);
        if ($file === null) {
            return 'Upload a ZIP to review products before importing.';
        }
        try {
            $changes = app(ShopCatalogArchive::class)->preview($file->getRealPath());

            return 'Create: '.(implode(', ', $changes['create']) ?: '—')
                .' · Update: '.(implode(', ', $changes['update']) ?: '—');
        } catch (ValidationException $exception) {
            return implode(' ', collect($exception->errors())->flatten()->all());
        }
    }

    private static function getFile(mixed $value): ?TemporaryUploadedFile
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        return $value instanceof TemporaryUploadedFile ? $value : null;
    }
}
