<?php

declare(strict_types=1);

namespace App\Filament\Support\Settings;

use App\Application\Settings\SettingDefinition;
use App\Application\Settings\SettingsOptions;
use App\Filament\Forms\Components\MediaAssetPicker;
use App\Support\Duration;
use App\Support\FileSize;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;

/**
 * @phpstan-type SettingFormValue string|int|float|bool|array<array-key, mixed>|null
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
class SettingsField
{
    /** Build the control. The form adds source actions, access control and field help. */
    public function make(SettingDefinition $definition): Field
    {
        $path = $this->getStatePath($definition);

        if ($definition->isSelect()) {
            return app(SettingsSelectField::class)->make($definition, $path);
        }

        return match ($definition->type) {
            'boolean' => Toggle::make($path)->live(),
            'media_asset' => MediaAssetPicker::make($path)->inDialog('form.'.$path),
            'secret' => ViewField::make($path)->view('filament.forms.settings-secret')
                ->viewData(['settingKey' => $definition->key]),
            default => $this->textInput($definition, $path),
        };
    }

    /** Explain the input format for controls that accept an explicit unit. */
    public function getInputHelp(SettingDefinition $definition): ?string
    {
        if ($definition->isSize()) {
            [$first, $second] = ($definition->maximum ?? PHP_INT_MAX) < 1_000_000
                ? ['16KiB', '16KB']
                : ['256KiB', '1MB'];

            return __('Use a whole size such as :first or :second. A number without a suffix means bytes.', [
                'first' => $first,
                'second' => $second,
            ]);
        }
        if ($definition->type === 'duration_list') {
            return __('Enter comma-separated durations, such as 3d, 168h, 14d.');
        }
        if ($definition->type === 'rent_duration') {
            return __('Enter a duration with a unit, such as 60s, 2h or 30d.');
        }

        return $definition->type === 'duration' ? $this->durationHelp($definition) : null;
    }

    private function durationHelp(SettingDefinition $definition): string
    {
        if ($definition->isSelect()) {
            return __('Choose an allowed duration. Values such as 7d and 168h represent the same duration.');
        }

        if ($definition->unit === 's' && $definition->maximum !== null && $definition->maximum < 60) {
            $minimum = $definition->minimum ?? 1;
            $maximum = $definition->maximum;

            return __('Use :min to :max, for example :example. For reference, 1m equals 60s.', [
                'min' => $minimum.'s',
                'max' => $maximum.'s',
                'example' => min(max(5, $minimum), $maximum).'s',
            ]);
        }

        [$unit, $first, $second] = match ($definition->unit) {
            'm' => [__('minutes'), '5m', '300s'],
            'h' => [__('hours'), '2h', '120m'],
            'd' => [__('days'), '7d', '168h'],
            default => [__('seconds'), '60s', '1m'],
        };

        return __('Use a duration such as :first or :second. A number without a suffix means :unit.', [
            'first' => $first,
            'second' => $second,
            'unit' => $unit,
        ]);
    }

    /**
     * Map a stored value into the control's state for loading, previewing and comparing edits.
     *
     * @return SettingFormValue
     */
    public function getFormValue(SettingDefinition $definition, mixed $value): string|int|float|bool|array|null
    {
        if ($definition->multiSelect) {
            return SettingsOptions::listValues($value);
        }
        if ($definition->isSecret() || $value === null) {
            return null;
        }
        if ($definition->type === 'boolean') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }
        $text = is_array($value) ? implode(',', $value) : (string) $value;
        $unit = $definition->unit ?? 's';

        return match ($definition->type) {
            'duration' => $definition->isSelect() ? $text : $this->displayDuration($text, $unit),
            'size' => is_int($value) ? FileSize::compact($value) : $text,
            'duration_list' => implode(', ', array_map(
                fn (string $duration): string => $this->displayDuration($duration, $unit),
                array_map(trim(...), explode(',', $text)),
            )),
            default => $text,
        };
    }

    final protected function getStatePath(SettingDefinition $definition): string
    {
        return 'values.'.$definition->key;
    }

    private function textInput(SettingDefinition $definition, string $path): TextInput
    {
        $input = TextInput::make($path)->maxLength(2048);
        if ($definition->allowCustomOption) {
            $input->datalist(static fn (): array => array_map(strval(...), array_keys(
                app(SettingsOptions::class)->forField($definition, static fn (): null => null) ?? [],
            )));
        }
        if (in_array($definition->type, ['duration_list', 'integer_list'], true)) {
            $input->live(onBlur: true);
        }

        return $input;
    }

    private function displayDuration(string $value, string $unit): string
    {
        return ctype_digit($value) ? Duration::compact((int) $value, $unit) : $value;
    }
}
