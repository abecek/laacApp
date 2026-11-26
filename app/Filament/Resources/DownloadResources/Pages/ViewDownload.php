<?php

declare(strict_types=1);

namespace App\Filament\Resources\DownloadResources\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Downloads\DownloadApiTokens;
use App\Application\Downloads\DownloadConfiguration;
use App\Application\Downloads\ManageReleases;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\DownloadResources\Actions\DeleteDownloadResourceAction;
use App\Filament\Resources\DownloadResources\DownloadResourceResource;
use App\Models\AdminUser;
use App\Models\Downloads\DownloadResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\QueryException;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

/**
 * @extends ViewRecord<DownloadResource>
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class ViewDownload extends ViewRecord
{
    protected static string $resource = DownloadResourceResource::class;

    protected string $view = 'filament.resources.downloads.view';

    public function deleteDraftAction(): Action
    {
        return Action::make('deleteDraft')->label('Delete draft')->color('danger')
            ->visible(fn (): bool => DownloadResourceResource::canEdit($this->getRecord()))
            ->requiresConfirmation()
            ->modalDescription('This permanently removes the draft and any files uploaded for it.')
            ->action(function (array $arguments, Action $action): void {
                $actor = Filament::auth()->user();
                abort_unless($actor instanceof AdminUser, 403);
                $releaseId = $arguments['releaseId'] ?? null;
                abort_unless(is_string($releaseId), 404);

                try {
                    app(ManageReleases::class)->deleteDraft($actor, $this->getRecord()->id, $releaseId);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Could not delete the draft')
                        ->body($exception->validator->errors()->first())->send();
                    $action->halt();
                } catch (QueryException $exception) {
                    report($exception);
                    Notification::make()->danger()->title('Could not delete the draft')
                        ->body('Try again.')->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Draft deleted')->send();
            });
    }

    /** Provide the usual Filament actions and keep uploading a new version one click away. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label('Back to downloads')->icon(Heroicon::ArrowLeft)
                ->color('gray')->url(DownloadResourceResource::getUrl()),
            Action::make('upload')->label('Upload new version')
                ->visible(fn (): bool => DownloadResourceResource::canUploadNewVersion())
                ->url(fn (): string => DownloadResourceResource::getUrl('upload', [
                    'resource' => $this->getRecord()->id,
                ])),
            EditAction::make()->label('Edit resource')
                ->using(function (DownloadResource $record, array $data): DownloadResource {
                    return DownloadResourceResource::saveFromPanel(
                        $record->id,
                        $data,
                        $this->getMountedActionSchema()?->getStatePath() ?? '',
                    );
                }),
            DeleteDownloadResourceAction::make()
                ->successRedirectUrl(DownloadResourceResource::getUrl()),
        ];
    }

    /** Load only the releases for the resource the administrator opened. */
    protected function getViewData(): array
    {
        $permissions = app(AdminPermissionChecker::class);
        $resource = $this->getRecord();
        $canManageApiTokens = app(DownloadApiTokens::class)->canManage();

        return [
            'resource' => $resource,
            'submissionErrors' => session()->get('errors', new ViewErrorBag),
            'releases' => $resource->releases()->latest()->paginate(15),
            'isEditor' => $permissions->currentCan(AdminPermissionKey::DownloadsEdit),
            'canDeleteResource' => DownloadResourceResource::canDelete($resource),
            'isUploader' => DownloadResourceResource::canUploadToDraft(),
            'isPublisher' => $permissions->currentCan(AdminPermissionKey::DownloadsPublish),
            'apiAuthenticationEnabled' => app(DownloadConfiguration::class)->isApiAuthenticationEnabled(),
            'apiTokens' => $canManageApiTokens
                ? $resource->apiTokens()->latest('id')->get(['id', 'name', 'created_at'])
                : null,
            'now' => now('UTC')->toDateTimeString(),
        ];
    }
}
