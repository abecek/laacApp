<?php

declare(strict_types=1);

namespace App\Filament\Resources\CmsPages\Pages;

use App\Application\Content\CmsPageEditor;
use App\Application\Localization\PublicLocaleRegistry;
use App\Filament\Forms\Components\RichEditor\Actions\EditContentImageAction;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use App\Filament\Resources\CmsPages\CmsPageResource;
use App\Models\Content\ContentEntry;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class EditCmsPage extends EditRecord
{
    use SavesCmsPages;

    protected static string $resource = CmsPageResource::class;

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
        $data['translations'] = app(CmsPageEditor::class)->getFormTranslations($record);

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

        return $this->saveCmsPage($record, $data);
    }
}
