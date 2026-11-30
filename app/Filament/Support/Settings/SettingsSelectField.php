<?php

declare(strict_types=1);

namespace App\Filament\Support\Settings;

use App\Application\Settings\SettingDefinition;
use App\Application\Settings\SettingsDefinitions;
use App\Application\Settings\SettingsOptions;
use App\Application\Settings\SettingsOverrideValues;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class SettingsSelectField
{
    public function make(SettingDefinition $definition, string $path): Select
    {
        $select = Select::make($path)->live()->options(
            fn (Get $get): array => $this->labels($definition, $get, $path),
        );

        if ($definition->multiSelect) {
            return $select->multiple()->searchable()->reorderable();
        }

        if ($definition->optionsSource === 'game-profiles') {
            return $select->searchable()
                ->createOptionAction(fn (Action $action): Action => $action->visible(
                    fn (Get $get): bool => $this->options($definition, $get) === null,
                ))
                ->createOptionForm([
                    TextInput::make('profile')->label(__('Profile identifier'))->required()->maxLength(64)
                        ->regex('/^[a-z0-9][a-z0-9._-]{0,63}$/D'),
                ])
                ->createOptionUsing(static fn (array $data): string => (string) $data['profile']);
        }

        return $select;
    }

    /** @return array<int|string, string> */
    private function labels(SettingDefinition $definition, Get $get, string $path): array
    {
        $options = $this->options($definition, $get);
        if ($options !== null) {
            return array_map(static fn (string $label): string => __($label), $options);
        }

        $current = $get($path);
        $labels = ['auto' => __('Automatic')];
        if ($get('values.DEPLOYMENT_GAME_DATABASE_GAME_DRIVER') === 'example') {
            $labels['example-v1'] = 'example-v1';
        }
        if (is_string($current) && $current !== '') {
            $labels[$current] ??= $current;
        }

        return $labels;
    }

    /** @return array<int|string, string>|null */
    private function options(SettingDefinition $definition, Get $get): ?array
    {
        return app(SettingsOptions::class)->forField($definition, static function (string $key) use ($get): mixed {
            $parent = SettingsDefinitions::all()[$key];

            return $parent->isSecret() ? app(SettingsOverrideValues::class)->saved($parent) : $get('values.'.$key);
        });
    }
}
