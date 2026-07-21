<?php

declare(strict_types=1);

namespace App\Filament\Resources\CmsPages\Pages;

use App\Application\Content\CmsPageEditor;
use App\Application\Localization\PublicLocaleRegistry;
use App\Filament\Forms\Components\RichEditor\Actions\EditContentImageAction;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use App\Filament\Resources\CmsPages\CmsPageResource;
use App\Models\AdminUser;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class CreateCmsPage extends CreateRecord
{
    protected static string $resource = CmsPageResource::class;

    public string $contentLocale = 'en';

    public function mount(): void
    {
        $this->contentLocale = app(PublicLocaleRegistry::class)->default();
        parent::mount();
    }

    public function editHtmlSourceAction(): Action
    {
        return EditHtmlSourceAction::make();
    }

    public function editContentImageAction(): Action
    {
        return EditContentImageAction::make();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(CmsPageEditor::class)->save($actor, null, $data);
    }
}
