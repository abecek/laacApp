<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Settings\SettingsChangeSet;
use App\Application\Settings\SettingsCsv;
use App\Application\Settings\SettingsDefinitions;
use App\Application\Settings\SettingsEditor;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Support\ApplicationSettingsForm;
use App\Filament\Support\Settings\SettingsField;
use App\Models\AdminUser;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @phpstan-import-type SettingFormValue from SettingsField
 *
 * @phpstan-type PendingSettings array{
 *     revision: int, changes: array<string, string|null>, warnings: list<string>,
 *     notices: array<string, list<string>>, source: 'settings'|'csv'
 * }
 *
 * @property Schema $form
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class ApplicationSettings extends Page
{
    protected static ?string $title = 'Settings';

    protected static ?string $slug = 'settings';

    protected static ?string $navigationLabel = 'System Settings';

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 11;

    protected string $view = 'filament.pages.application-settings';

    /** @var array<string, mixed> */
    public array $data = [];

    public string $activeSettingsTab = 'Portal & Content';

    #[Locked]
    public int $revision;

    #[Locked]
    public ?string $pendingToken = null;

    /** @var array<string, array{action: string, previous: mixed, preview: SettingFormValue}> */
    #[Locked]
    public array $sourceChanges = [];

    public static function canAccess(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::SettingsView);
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
        $this->loadForm();
    }

    public function form(Schema $schema): Schema
    {
        return app(ApplicationSettingsForm::class)->build($schema);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')->label(__('Export CSV'))
                ->action(fn (): StreamedResponse => $this->downloadCsv()),
            Action::make('importCsv')->label(__('Import CSV'))
                ->visible(fn (): bool => $this->canUpdate())
                ->modalSubmitActionLabel(__('Preview import'))
                ->schema([
                    FileUpload::make('file')->label(__('Settings CSV'))->required()->storeFiles(false)
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->maxSize(1024)
                        ->helperText(__('Upload the raw override CSV exported from Settings.')),
                    Toggle::make('restoreMissing')->label(__('Restore from backup'))
                        ->helperText(implode(' ', [
                            __('Leave this off to update only the settings listed in the CSV.'),
                            __('Turn it on to also remove saved database values for editable fields omitted from the file.'),
                            __('Those fields use the current value from .env or the LAAC default.'),
                            __('Encrypted fields change only when the CSV includes them.'),
                            __('Review the proposed changes before confirming the import.'),
                        ]))
                        ->default(false),
                ])->action(function (array $data): void {
                    try {
                        $this->previewCsv(data_get($data, 'file'), data_get($data, 'restoreMissing') === true);
                    } catch (ValidationException $exception) {
                        $path = $this->getMountedActionSchema()?->getStatePath();
                        throw ValidationException::withMessages([
                            $path.'.file' => $exception->errors()['file'] ?? [$exception->getMessage()],
                        ]);
                    }
                }),
            Action::make('refreshSettingsCache')->label(__('Refresh settings cache'))
                ->visible(fn (): bool => app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::SettingsRefresh))
                ->action(function (): void {
                    app(SettingsEditor::class)->refreshCache($this->actor());
                    $this->loadForm();
                    Notification::make()->success()->title(__('Settings cache refreshed'))->send();
                }),
        ];
    }

    public function canUpdate(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::SettingsUpdate);
    }

    /** Preview a source change in the form while leaving the saved setting intact. */
    public function stageSourceAction(string $key, string $action): void
    {
        $actor = $this->actor();
        $definition = SettingsDefinitions::all()[$key] ?? abort(404);
        $editor = app(SettingsEditor::class);
        abort_unless($editor->canEdit($actor, $definition), 403);

        if ($action === 'undo') {
            if (isset($this->sourceChanges[$key])) {
                $this->data['values'][$key] = $this->sourceChanges[$key]['previous'];
                unset($this->sourceChanges[$key]);
                $this->resetValidation('data.values.'.$key);
            }

            return;
        }

        $form = app(ApplicationSettingsForm::class);
        $status = $editor->describe($definition);
        abort_unless(isset($form->getSourceOptions($definition, $status)[$action]), 422);
        $preview = $form->displayValue($definition, match ($action) {
            'inherit' => $status['inherited'],
            'default' => $status['default'],
            default => $status['value'],
        });
        $previous = $definition->isSecret() ? null : (
            array_key_exists($key, $this->sourceChanges)
                ? $this->sourceChanges[$key]['previous']
                : ($this->data['values'][$key] ?? null)
        );
        $this->sourceChanges[$key] = ['action' => $action, 'previous' => $previous, 'preview' => $preview];
        $this->data['values'][$key] = $preview;
        $this->resetValidation('data.values.'.$key);
    }

    /** Use normal editing if the admin changes the value after previewing a source. */
    public function getPendingSourceAction(string $key): string
    {
        $change = $this->sourceChanges[$key] ?? null;

        return $change !== null && ($this->data['values'][$key] ?? null) === $change['preview']
            ? $change['action'] : 'current';
    }

    /** @param array<string, mixed> $secrets */
    public function save(#[SensitiveParameter] array $secrets = []): void
    {
        $actor = $this->actor();
        abort_unless($this->canUpdate(), 403);
        $this->resetValidation();
        $editor = app(SettingsEditor::class);
        $input = $this->formChanges($actor, $editor, $secrets);

        try {
            $plan = $editor->prepare($actor, $input, $this->revision);
            if ($plan->warnings !== []) {
                $this->queueConfirmation($plan, 'settings');

                return;
            }
            $editor->apply($actor, $plan);
            $this->saved();
        } catch (ValidationException $exception) {
            $this->reportFormErrors($exception);
        }
    }

    /** @return array{SettingsChangeSet, 'settings'|'csv'}|null */
    public function pending(): ?array
    {
        return $this->pendingToken === null ? null : $this->decodePending(Cache::get($this->pendingKey()));
    }

    public function confirmSettings(): void
    {
        $actor = $this->actor();
        abort_unless($this->canUpdate(), 403);
        $pending = $this->decodePending(Cache::pull($this->pendingKey()));
        $this->pendingToken = null;
        $this->dispatch('close-modal', id: 'confirm-application-settings');
        if ($pending === null) {
            Notification::make()->danger()->title(__('The settings preview expired. Start again.'))->send();

            return;
        }
        [$plan, $source] = $pending;
        try {
            if ($source === 'csv') {
                app(SettingsCsv::class)->apply($actor, $plan, true);
                $this->saved();

                return;
            }
            app(SettingsEditor::class)->apply($actor, $plan, true);
            $this->saved();
        } catch (ValidationException $exception) {
            $this->reportFormErrors($exception);
        }
    }

    private function loadForm(): void
    {
        $editor = app(SettingsEditor::class);
        $form = app(ApplicationSettingsForm::class);
        $values = [];
        foreach (SettingsDefinitions::all() as $key => $definition) {
            $values[$key] = $form->displayValue($definition, $editor->describe($definition)['value']);
        }
        $this->revision = $editor->revision();
        $this->sourceChanges = [];
        $this->form->fill(['values' => $values]);
    }

    /**
     * @param  array<string, mixed>  $secrets
     * @return array<string, array{action: string, value?: mixed}>
     */
    private function formChanges(AdminUser $actor, SettingsEditor $editor, #[SensitiveParameter] array $secrets): array
    {
        $input = [];
        foreach (SettingsDefinitions::all() as $key => $definition) {
            if (! $editor->canEdit($actor, $definition)) {
                continue;
            }
            $action = $this->getPendingSourceAction($key);
            $value = $definition->isSecret() ? ($secrets[$key] ?? null) : ($this->data['values'][$key] ?? null);
            if ($action === 'current') {
                $original = app(ApplicationSettingsForm::class)->displayValue($definition, $editor->describe($definition)['value']);
                if ($value === $original || ($definition->isSecret() && ($value === null || $value === ''))) {
                    continue;
                }
                $action = 'override';
            }
            $input[$key] = ['action' => $action, 'value' => $value];
        }

        return $input;
    }

    private function downloadCsv(): StreamedResponse
    {
        $actor = $this->actor();
        $includeSecrets = app(AdminPermissionChecker::class)->can($actor, AdminPermissionKey::SettingsSecrets);
        $filename = 'laac-settings-'.now('UTC')->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($actor, $includeSecrets): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                throw new RuntimeException('Unable to open the CSV output.');
            }
            try {
                app(SettingsCsv::class)->export($actor, $stream, $includeSecrets);
            } finally {
                fclose($stream);
            }
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** @SuppressWarnings("PHPMD.BooleanArgumentFlag") */
    private function previewCsv(mixed $upload, bool $restoreMissing): void
    {
        $actor = $this->actor();
        abort_unless($this->canUpdate(), 403);
        if (! $upload instanceof TemporaryUploadedFile) {
            throw ValidationException::withMessages(['file' => __('Choose a CSV file.')]);
        }
        $stream = $upload->readStream();
        if (! is_resource($stream)) {
            throw ValidationException::withMessages(['file' => __('The uploaded file could not be read.')]);
        }
        try {
            $plan = app(SettingsCsv::class)->preview($actor, $stream, $restoreMissing);
        } finally {
            fclose($stream);
            $upload->delete();
        }
        $this->queueConfirmation($plan, 'csv');
    }

    /**
     * Cache only arrays and scalar values so the preview works without deserializing PHP objects.
     *
     * @param  'settings'|'csv'  $source
     */
    private function queueConfirmation(SettingsChangeSet $plan, string $source): void
    {
        $this->pendingToken = bin2hex(random_bytes(16));
        Cache::put($this->pendingKey(), [
            'revision' => $plan->revision,
            'changes' => $plan->changes,
            'warnings' => $plan->warnings,
            'notices' => $plan->notices,
            'source' => $source,
        ], now()->addMinutes(10));
        $this->dispatch('open-modal', id: 'confirm-application-settings');
    }

    /**
     * Rebuild the change set from the cached preview. Missing or obsolete previews expire.
     *
     * @return array{SettingsChangeSet, 'settings'|'csv'}|null
     */
    private function decodePending(mixed $payload): ?array
    {
        if (! Arr::has($payload, ['revision', 'changes', 'warnings', 'notices', 'source'])) {
            return null;
        }

        /** @var PendingSettings $payload */
        $plan = new SettingsChangeSet(
            $payload['revision'],
            $payload['changes'],
            $payload['warnings'],
            $payload['notices'],
        );

        return [$plan, $payload['source']];
    }

    private function pendingKey(): string
    {
        return 'laac:settings-preview:'.$this->actor()->id.':'.$this->pendingToken;
    }

    private function actor(): AdminUser
    {
        $admin = app(AdminPermissionChecker::class)->currentAdminUser();
        abort_unless($admin instanceof AdminUser && self::canAccess(), 403);

        return $admin;
    }

    private function saved(): void
    {
        $this->loadForm();
        Notification::make()->success()->title(__('Settings saved'))->send();
    }

    private function reportFormErrors(ValidationException $exception): void
    {
        $errors = $exception->errors();
        $definitions = SettingsDefinitions::all();
        $fieldsWithErrors = array_intersect_key($definitions, $errors);
        $tabsWithErrors = array_column($fieldsWithErrors, 'section');
        $this->activeSettingsTab = $tabsWithErrors[0] ?? $this->activeSettingsTab;

        foreach ($errors as $key => $messages) {
            foreach ($messages as $message) {
                $this->addError('data.values.'.$key, __($message));
            }
        }
        Notification::make()->danger()->title(__('Settings could not be saved'))
            ->body(__($exception->validator->errors()->first()))->send();
    }
}
