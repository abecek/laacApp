<?php

declare(strict_types=1);

namespace App\Filament\Support\Settings;

use App\Application\Settings\SettingDefinition;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class PublicThemeSettingsField extends SettingsField
{
    /** Offer the themes installed with the current deployment. */
    public function make(SettingDefinition $definition): Field
    {
        $themes = [];
        foreach (glob(resource_path('views/themes/*'), GLOB_ONLYDIR) ?: [] as $directory) {
            $name = basename($directory);
            $themes[$name] = ucfirst($name);
        }

        return Select::make($this->getStatePath($definition))->options($themes);
    }
}
