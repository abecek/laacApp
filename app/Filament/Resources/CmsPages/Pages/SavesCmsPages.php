<?php

declare(strict_types=1);

namespace App\Filament\Resources\CmsPages\Pages;

use App\Application\Content\CmsPageEditor;
use App\Application\Content\ContentOperationsLogger;
use App\Models\AdminUser;
use App\Models\Content\ContentEntry;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
trait SavesCmsPages
{
    public string $contentLocale = 'en';

    /**
     * Map editor validation to form fields and show the first affected language tab.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    protected function saveCmsPage(?ContentEntry $page, array $data): ContentEntry
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        try {
            return app(CmsPageEditor::class)->save($actor, $page, $data);
        } catch (ValidationException $exception) {
            $prefix = $this->cmsFormPrefix();
            $messages = [];
            foreach ($exception->errors() as $field => $errors) {
                $messages[$prefix.$field] = $errors;
            }

            $formException = ValidationException::withMessages($messages);
            $this->onValidationError($formException);

            throw $formException;
        } catch (QueryException $exception) {
            app(ContentOperationsLogger::class)->cmsPageSaveFailed($page?->id, $exception);
            Notification::make()->danger()->title('Could not confirm the save')
                ->body('The database returned an error. Your edits are still in the form.')->persistent()->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    /** Give visible feedback for validation raised by the CMS form or its application service. */
    protected function onValidationError(ValidationException $exception): void
    {
        parent::onValidationError($exception);
        $prefix = $this->cmsFormPrefix();
        foreach ($exception->errors() as $field => $errors) {
            if (! str_starts_with($field, $prefix)) {
                continue;
            }

            $relativeField = substr($field, strlen($prefix));
            if (preg_match('/^translations\.([^.]+)\./', $relativeField, $matches) === 1) {
                $this->contentLocale = $matches[1];
            }
            Notification::make()->danger()->title('Could not save the page')
                ->body($errors[0] ?? 'Check the form and try again.')->send();

            return;
        }
    }

    private function cmsFormPrefix(): string
    {
        $statePath = $this->getSchema('form')?->getStatePath() ?? 'data';

        return $statePath === '' ? '' : $statePath.'.';
    }
}
