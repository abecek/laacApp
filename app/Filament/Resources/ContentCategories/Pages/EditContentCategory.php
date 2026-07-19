<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentCategories\Pages;

use App\Application\Content\ContentCategoryEditor;
use App\Filament\Resources\ContentCategories\ContentCategoryResource;
use App\Models\AdminUser;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentCategoryTranslation;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class EditContentCategory extends EditRecord
{
    protected static string $resource = ContentCategoryResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        assert($record instanceof ContentCategory);
        $record->loadMissing('translations');
        $data['translations'] = $record->translations
            ->mapWithKeys(fn (ContentCategoryTranslation $translation): array => [
                $translation->locale => [
                    'title' => $translation->title,
                    'slug' => $translation->slug,
                    'description' => $translation->description,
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
        assert($record instanceof ContentCategory);
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(ContentCategoryEditor::class)->save($actor, $record, $data);
    }
}
