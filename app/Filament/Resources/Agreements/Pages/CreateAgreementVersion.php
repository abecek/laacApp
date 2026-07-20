<?php

declare(strict_types=1);

namespace App\Filament\Resources\Agreements\Pages;

use App\Application\Consent\AgreementVersionEditor;
use App\Filament\Forms\Components\RichEditor\Actions\EditContentImageAction;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use App\Filament\Resources\Agreements\AgreementResource;
use App\Models\AdminUser;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class CreateAgreementVersion extends CreateRecord
{
    protected static string $resource = AgreementResource::class;

    public function editHtmlSourceAction(): Action
    {
        return EditHtmlSourceAction::make();
    }

    public function editContentImageAction(): Action
    {
        return EditContentImageAction::make();
    }

    /** @param array<string, mixed> $data
     * @throws Throwable
     */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(AgreementVersionEditor::class)->save($actor, null, $data);
    }
}
