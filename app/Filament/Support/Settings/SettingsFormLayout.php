<?php

declare(strict_types=1);

namespace App\Filament\Support\Settings;

use App\Application\Settings\SettingDefinition;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class SettingsFormLayout
{
    /**
     * Build tabs and expandable sections from the settings catalog.
     *
     * @param  array<string, SettingDefinition>  $definitions
     * @param  callable(SettingDefinition): Field  $makeField
     * @return array<string, Tab>
     */
    public function getTabs(array $definitions, callable $makeField): array
    {
        $groups = [];
        foreach ($definitions as $definition) {
            $groups[$definition->section][$definition->group][] = $definition;
        }

        $tabs = [];
        foreach ($groups as $label => $sections) {
            $components = [];
            foreach ($sections as $name => $sectionDefinitions) {
                $components[] = Section::make(__($name))
                    ->collapsed()
                    ->columns(2)
                    ->schema($this->getSectionComponents($sectionDefinitions, $makeField));
            }

            $tabs[$label] = Tab::make(__($label))->schema($components);
        }

        return $tabs;
    }

    /**
     * Render optional subsections without affecting the state paths of their fields.
     *
     * @param  list<SettingDefinition>  $definitions
     * @param  callable(SettingDefinition): Field  $makeField
     * @return list<Field|Section>
     */
    private function getSectionComponents(array $definitions, callable $makeField): array
    {
        $fieldsBySubgroup = [];
        foreach ($definitions as $definition) {
            $fieldsBySubgroup[$definition->subgroup ?? ''][] = $makeField($definition);
        }

        $components = [];
        foreach ($fieldsBySubgroup as $heading => $fields) {
            if ($heading === '') {
                array_push($components, ...$fields);

                continue;
            }

            $components[] = Section::make(__($heading))
                ->secondary()
                ->collapsed()
                ->columnSpanFull()
                ->columns(2)
                ->schema($fields);
        }

        return $components;
    }
}
