<?php

declare(strict_types=1);

namespace App\Filament\Resources\SeoPages\Pages;

use App\Application\Content\SystemSeoPageEditor;
use App\Filament\Resources\SeoPages\SeoPageResource;
use App\Models\AdminUser;
use App\Models\Content\SeoPage;
use App\Models\Content\SeoPageTranslation;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class EditSeoPage extends EditRecord
{
    protected static string $resource = SeoPageResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        assert($record instanceof SeoPage);
        $record->loadMissing('translations');
        $data['translations'] = $record->translations
            ->mapWithKeys(fn (SeoPageTranslation $translation): array => [
                $translation->locale => [
                    'seo_title' => $translation->seo_title,
                    'meta_description' => $translation->meta_description,
                ],
            ])
            ->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof SeoPage);
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(SystemSeoPageEditor::class)->update($actor, $record, $data);
    }
}
