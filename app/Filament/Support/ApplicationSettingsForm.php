<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Settings\SettingCipher;
use App\Application\Settings\SettingDefinition;
use App\Application\Settings\SettingsDefinitions;
use App\Application\Settings\SettingsDependencies;
use App\Application\Settings\SettingsEditor;
use App\Application\Settings\SettingsOverrideValues;
use App\Filament\Pages\ApplicationSettings;
use App\Filament\Support\Settings\PublicThemeSettingsField;
use App\Filament\Support\Settings\SettingsField;
use App\Filament\Support\Settings\SettingsFormLayout;
use App\Models\AdminUser;
use App\Support\Duration;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * @phpstan-import-type SettingStatus from SettingsOverrideValues
 * @phpstan-import-type SettingFormValue from SettingsField
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.ExcessiveClassComplexity")
 */
final class ApplicationSettingsForm
{
    /** @var array<string, class-string<SettingsField>> */
    private const array FIELD_OVERRIDES = [
        'PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME' => PublicThemeSettingsField::class,
    ];

    public function build(Schema $schema): Schema
    {
        $tabs = app(SettingsFormLayout::class)->getTabs(SettingsDefinitions::all(), $this->settingField(...));

        return $schema->statePath('data')->components([
            Tabs::make('Settings')
                ->extraAttributes(['class' => 'laac-settings-tabs'])
                ->livewireProperty('activeSettingsTab')
                ->tabs($tabs),
        ]);
    }

    /**
     * Use the same field-specific state when loading, previewing and saving.
     *
     * @phpstan-return SettingFormValue
     */
    public function displayValue(SettingDefinition $definition, mixed $value): string|int|float|bool|array|null
    {
        return $this->getField($definition)->getFormValue($definition, $value);
    }

    /**
     * Offer only actions that change the saved source or restore a different fallback.
     *
     * @param  array<string, mixed>  $status  The effective and inherited setting values.
     *
     * @phpstan-param SettingStatus $status
     *
     * @return array<string, string>
     */
    public function getSourceOptions(SettingDefinition $definition, array $status): array
    {
        if ($definition->isSecret()) {
            if ($status['overridden']) {
                return ['inherit' => $status['deployed'] ? __('Use value from .env') : __('Remove database value')];
            }

            return $status['deploymentConfigured'] ? ['copy_deployment' => __('Save .env value to database')] : [];
        }

        $options = [];
        if ($status['deployed']) {
            $options = $status['overridden']
                ? ['inherit' => __('Use value from .env')]
                : ['override' => __('Save .env value to database')];
        }
        if ($this->canRestoreDefault($definition, $status)) {
            $options['default'] = __('Restore LAAC default');
        }

        return $options;
    }

    private function settingField(SettingDefinition $definition): Field
    {
        $key = $definition->key;
        $editor = app(SettingsEditor::class);
        $actor = app(AdminPermissionChecker::class)->currentAdminUser();
        $editable = $actor instanceof AdminUser && $editor->canEdit($actor, $definition);
        $status = $editor->describe($definition);
        $field = $this->getField($definition);
        $helper = implode(' ', array_filter([
            __($definition->description),
            ...$this->deploymentHelp($definition, $status),
            $definition->isSecret() ? $this->getSecretHelp($status['configured']) : null,
        ]));

        $input = $field->make($definition);
        if ($definition->isSecret()) {
            $input->viewData([
                'secretMask' => $status['configured'] ? str_repeat('*', $status['secretLength'] ?? 2) : null,
            ]);
        }

        return $input
            ->label(__($definition->label))
            ->belowContent(function (Get $get) use ($definition, $helper): array {
                $issues = app(SettingsDependencies::class)->messages(
                    $definition,
                    fn (string $key): mixed => $get('values.'.$key),
                );

                $notes = [Text::make(implode(' ', [$helper, ...$issues]))];
                if ($definition->impact !== null) {
                    $notes[] = Text::make(__($definition->impact));
                }

                return $notes;
            })
            ->extraFieldWrapperAttributes(['class' => 'laac-settings-field'])
            ->disabled(fn (ApplicationSettings $livewire): bool => $this->isFieldDisabled($definition, $livewire, $editable))
            ->afterLabel(View::make('filament.forms.settings-source-menu')->viewData(
                fn (ApplicationSettings $livewire): array => [
                    ...$this->getSourceMenu($definition, $status, $livewire, $editable, $field->getInputHelp($definition)),
                    'disabledLabel' => $input->isDisabled()
                        ? __(':field is disabled.', ['field' => __($definition->label)])
                        : null,
                ],
            ));
    }

    /** @SuppressWarnings("PHPMD.BooleanArgumentFlag") */
    private function isFieldDisabled(SettingDefinition $definition, ApplicationSettings $livewire, bool $editable): bool
    {
        return ! $editable || ($definition->isSecret()
                && in_array($livewire->getPendingSourceAction($definition->key), ['inherit', 'copy_deployment'], true));
    }

    /**
     * @param  array<string, mixed>  $status  The effective and inherited setting values.
     *
     * @phpstan-param SettingStatus $status
     */
    private function canRestoreDefault(SettingDefinition $definition, array $status): bool
    {
        if (! $status['deployed']) {
            return $status['overridden'];
        }

        $default = $this->displayValue($definition, $status['default']);

        return $default !== $this->displayValue($definition, $status['inherited'])
            && $default !== $this->displayValue($definition, $status['value']);
    }

    /**
     * Identify a deployment field before the operator saves a draft.
     *
     * @param  array<string, mixed>  $status  The effective and inherited setting values.
     *
     * @phpstan-param SettingStatus $status
     *
     * @return list<string>
     */
    private function deploymentHelp(SettingDefinition $definition, array $status): array
    {
        if (! $definition->deploymentOnly) {
            return [];
        }

        $help = [];
        if (! $definition->readOnly) {
            $help[] = __('Save a draft here and prepare it from the deployment shell to apply it.');
        }
        if ($status['overridden'] && ! $definition->isSecret()) {
            $value = $this->displayValue($definition, $status['inherited']);
            $active = match ($value) {
                true => __('Enabled'),
                false => __('Disabled'),
                default => is_array($value) ? implode(', ', $value)
                    : (is_scalar($value) && $value !== '' ? (string) $value : '—'),
            };
            $help[] = __('Active deployment value :value', ['value' => $active]);
        }

        return $help;
    }

    /**
     * Present the source a staged action will use when saved.
     *
     * @param  array<string, mixed>  $status  The effective and inherited setting values.
     *
     * @phpstan-param SettingStatus $status
     *
     * @return array{
     *     key: string, envKey: string, menuLabel: string, source: string, pending: bool, unitBadge: '_TIME'|'_SIZE'|null,
     *     unitHelp: ?string, defaultHelp: ?string, options: array<string, string>, isCritical: bool
     * }
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    private function getSourceMenu(
        SettingDefinition $definition,
        array $status,
        ApplicationSettings $livewire,
        bool $editable,
        ?string $unitHelp,
    ): array {
        $key = $definition->key;
        $action = $livewire->getPendingSourceAction($key);
        $options = $editable ? $this->getSourceOptions($definition, $status) : [];
        unset($options[$action]);
        if ($editable && isset($livewire->sourceChanges[$key])) {
            $options['undo'] = __('Undo source change');
        }

        $databaseSource = $definition->deploymentOnly ? __('Deployment draft') : __('Database');
        $source = match ($action) {
            'inherit' => $status['deployed'] ? '.env' : __('LAAC default'),
            'default' => $status['deployed'] ? $databaseSource : __('LAAC default'),
            'override', 'copy_deployment' => $databaseSource,
            default => match ($status['source']) {
                'Override' => $databaseSource,
                'Deployment' => '.env',
                default => __('LAAC default'),
            },
        };

        return [
            'key' => $key,
            'envKey' => $definition->envKey(),
            'menuLabel' => __('Source options for :field', ['field' => __($definition->label)]),
            'unitBadge' => match (true) {
                $definition->isDuration() => '_TIME',
                $definition->isSize() => '_SIZE',
                default => null,
            },
            'unitHelp' => $unitHelp,
            'isCritical' => $definition->impact !== null,
            'source' => $source,
            'pending' => $action !== 'current',
            'defaultHelp' => $definition->isSecret() ? null : $this->getDefaultHelp($definition, $status['default']),
            'options' => $options,
        ];
    }

    /** Keep secrets on the password control that submits outside Livewire's public form state. */
    private function getField(SettingDefinition $definition): SettingsField
    {
        $field = self::FIELD_OVERRIDES[$definition->key] ?? SettingsField::class;

        return app($definition->isSecret() ? SettingsField::class : $field);
    }

    private function getSecretHelp(bool $configured): string
    {
        $hasEncryptionKey = app(SettingCipher::class)->isConfigured();

        return match (true) {
            ! $hasEncryptionKey => __('Set SETTINGS_ENCRYPTION_KEY to save encrypted overrides.'),
            $configured => __('Secret configured.'),
            default => __('Secret not configured.'),
        };
    }

    private function getDefaultHelp(SettingDefinition $definition, mixed $value): string
    {
        $default = $definition->isSelect() && $definition->isDuration() && is_int($value)
            ? Duration::compact($value, $definition->unit ?? 's')
            : app(SettingsField::class)->getFormValue($definition, $value);

        return __('LAAC default').': '.match ($default) {
            true => __('Enabled'), false => __('Disabled'), null, '' => '—',
            default => is_array($default) ? implode(', ', $default)
                : (is_scalar($default) ? __($definition->choiceLabels[(string) $default] ?? (string) $default) : '—'),
        };
    }
}
