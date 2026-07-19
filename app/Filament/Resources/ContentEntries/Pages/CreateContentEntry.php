<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentEntries\Pages;

use App\Application\Content\ContentEntryEditor;
use App\Application\Localization\PublicLocaleRegistry;
use App\Filament\Forms\Components\RichEditor\Actions\EditContentImageAction;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use App\Filament\Resources\ContentEntries\ContentEntryResource;
use App\Models\AdminUser;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class CreateContentEntry extends CreateRecord
{
    protected static string $resource = ContentEntryResource::class;

    public string $contentLocale = 'en';

    public function mount(): void
    {
        $this->contentLocale = app(PublicLocaleRegistry::class)->default();

        parent::mount();
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    public function editHtmlSourceAction(): Action
    {
        return EditHtmlSourceAction::make();
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") */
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

        return app(ContentEntryEditor::class)->save($actor, null, $data);
    }
}
