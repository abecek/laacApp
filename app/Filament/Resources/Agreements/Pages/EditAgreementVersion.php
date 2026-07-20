<?php

declare(strict_types=1);

namespace App\Filament\Resources\Agreements\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Consent\AgreementVersionEditor;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Consent\AgreementStatus;
use App\Filament\Forms\Components\RichEditor\Actions\EditContentImageAction;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use App\Filament\Resources\Agreements\AgreementResource;
use App\Models\AdminUser;
use App\Models\Consent\AgreementVersion;
use App\Models\Consent\AgreementVersionTranslation;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class EditAgreementVersion extends EditRecord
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

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->url(fn (): string => URL::temporarySignedRoute(
                    'admin.agreements.preview',
                    now()->addMinutes(10),
                    ['version' => $this->version()->getKey(), 'locale' => app()->getLocale()],
                ))
                ->openUrlInNewTab(),
            Action::make('publish')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->version()->status === AgreementStatus::Inactive
                    && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::AgreementsPublish))
                ->action(function (): void {
                    $record = $this->getRecord();
                    $actor = Filament::auth()->user();
                    abort_unless($record instanceof AgreementVersion && $actor instanceof AdminUser, 403);
                    app(AgreementVersionEditor::class)->publish($actor, $record);
                    $this->redirect(AgreementResource::getUrl('edit', ['record' => $record]));
                }),
        ];
    }

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        if ($this->version()->status === AgreementStatus::Active
            && ! app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::AgreementsPublishedUpdate)) {
            return [];
        }

        return parent::getFormActions();
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        assert($record instanceof AgreementVersion);
        $record->loadMissing('translations');
        $data['translations'] = $record->translations
            ->mapWithKeys(fn (AgreementVersionTranslation $translation): array => [
                $translation->locale => [
                    'title' => $translation->title,
                    'body' => $translation->body,
                ],
            ])->all();

        return $data;
    }

    /** @param array<string, mixed> $data
     * @throws Throwable
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof AgreementVersion);
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(AgreementVersionEditor::class)->save($actor, $record, $data);
    }

    private function version(): AgreementVersion
    {
        $record = $this->getRecord();
        assert($record instanceof AgreementVersion);

        return $record;
    }
}
