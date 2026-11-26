<?php

declare(strict_types=1);

namespace App\Filament\Resources\DownloadResources\Actions;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Downloads\ManageReleases;
use App\Filament\Resources\DownloadResources\DownloadResourceResource;
use App\Models\AdminUser;
use App\Models\Downloads\DownloadResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class DeleteDownloadResourceAction
{
    public static function make(): DeleteAction
    {
        return DeleteAction::make()->label('Delete resource')
            ->visible(fn (DownloadResource $record): bool => DownloadResourceResource::canEdit($record))
            ->disabled(fn (DownloadResource $record): bool => ! DownloadResourceResource::canDelete($record))
            ->tooltip(fn (DownloadResource $record): ?string => DownloadResourceResource::canDelete($record)
                ? null
                : 'Withdraw published releases and cancel upcoming schedules before deleting.')
            ->modalHeading(fn (DownloadResource $record): string => 'Delete '.$record->name)
            ->modalDescription(
                'This permanently removes the resource, all its versions, their uploaded files, and its API tokens.',
            )
            ->using(function (DownloadResource $record, Action $action): bool {
                $actor = app(AdminPermissionChecker::class)->currentAdminUser();
                abort_unless($actor instanceof AdminUser, 403);

                $warnings = [];
                try {
                    $warnings = app(ManageReleases::class)->deleteResource($actor, $record->id);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Could not delete the resource')
                        ->body($exception->validator->errors()->first())->send();
                    $action->halt();
                } catch (QueryException $exception) {
                    report($exception);
                    Notification::make()->danger()->title('Could not delete the resource')
                        ->body('The delete failed. Try again.')->send();
                    $action->halt();
                }

                if ($warnings !== []) {
                    $action->successNotification(Notification::make()->warning()
                        ->title('Resource deleted with file cleanup warnings')->body(implode(' ', $warnings)));
                }

                return true;
            });
    }
}
