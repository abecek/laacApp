<?php

declare(strict_types=1);

namespace App\Application\Settings;

final class SettingsDefinitions
{
    /** @return array<string, SettingDefinition> */
    public static function all(): array
    {
        static $definitions;
        if ($definitions !== null) {
            return $definitions;
        }

        $definitions = [];
        foreach ([
            ...(require __DIR__.'/fields.php'),
            ...(require __DIR__.'/fields-accounts.php'),
            ...(require __DIR__.'/fields-game.php'),
            ...(require __DIR__.'/fields-community.php'),
            ...(require __DIR__.'/fields-shop.php'),
            ...(require __DIR__.'/fields-operations.php'),
            ...(require __DIR__.'/fields-environment.php'),
        ] as $entry) {
            [$section, $group, $fields] = $entry;
            $groupOptions = $entry[3] ?? [];
            foreach ($fields as $key => $field) {
                $options = array_slice($field, 1) + $groupOptions;
                $definitions[$key] = new SettingDefinition($key, $field[0], $section, $group, ...$options);
            }
        }

        return $definitions;
    }
}
