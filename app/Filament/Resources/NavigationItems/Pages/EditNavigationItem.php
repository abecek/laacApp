<?php

declare(strict_types=1);

namespace App\Filament\Resources\NavigationItems\Pages;

use App\Application\Content\NavigationItemEditor;
use App\Filament\Resources\NavigationItems\NavigationItemResource;
use App\Models\AdminUser;
use App\Models\Content\NavigationItem;
use App\Models\Content\NavigationItemTranslation;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditNavigationItem extends EditRecord
{
    protected static string $resource = NavigationItemResource::class;

    /** Expose confirmed deletion through the same authorized, audited editor as the listing.
     * @return array<DeleteAction>
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Filament resource authorization uses static entry points.
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn (): bool => NavigationItemResource::canDelete($this->getRecord()))
                ->using(function (NavigationItem $record): bool {
                    $actor = Filament::auth()->user();
                    abort_unless($actor instanceof AdminUser, 403);
                    app(NavigationItemEditor::class)->delete($actor, $record);

                    return true;
                }),
        ];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $item = $this->getRecord();
        assert($item instanceof NavigationItem);
        $item->loadMissing('translations');
        $data['translations'] = $item->translations->mapWithKeys(
            fn (NavigationItemTranslation $translation): array => [
                $translation->locale => ['label' => $translation->label],
            ],
        )->all();

        return $data;
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof NavigationItem);
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(NavigationItemEditor::class)->save($actor, $record, $data);
    }
}
