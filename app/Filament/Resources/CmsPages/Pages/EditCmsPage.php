<?php

declare(strict_types=1);

namespace App\Filament\Resources\CmsPages\Pages;

use App\Application\Content\CmsPageEditor;
use App\Application\Localization\PublicLocaleRegistry;
use App\Filament\Forms\Components\RichEditor\Actions\EditContentImageAction;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use App\Filament\Resources\CmsPages\CmsPageResource;
use App\Models\AdminUser;
use App\Models\Content\ContentEntry;
use App\Models\Content\ContentEntryTranslation;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class EditCmsPage extends EditRecord
{
    protected static string $resource = CmsPageResource::class;

    public string $contentLocale = 'en';

    public function mount(int|string $record): void
    {
        $this->contentLocale = app(PublicLocaleRegistry::class)->default();
        parent::mount($record);
    }

    public function editHtmlSourceAction(): Action
    {
        return EditHtmlSourceAction::make();
    }

    public function editContentImageAction(): Action
    {
        return EditContentImageAction::make();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->url(
                    fn (): string => URL::temporarySignedRoute('admin.content.preview',
                        now()->addMinutes(10),
                        ['entry' => $this->getRecord()->getKey(),
                            'locale' => $this->contentLocale])
                )->openUrlInNewTab(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        assert($record instanceof ContentEntry);
        $record->loadMissing('translations');
        $data['translations'] = $record->translations->mapWithKeys(
            fn (ContentEntryTranslation $translation): array => [
                $translation->locale => [
                    'title' => $translation->title,
                    'slug' => $translation->slug,
                    'body' => $translation->body,
                    'seo_title' => $translation->seo_title,
                    'meta_description' => $translation->meta_description,
                    'is_indexable' => $translation->is_indexable,
                ],
            ]
        )->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof ContentEntry);
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(CmsPageEditor::class)->save($actor, $record, $data);
    }
}
