<?php

declare(strict_types=1);

namespace App\Application\Settings;

use Closure;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class SettingsDependencies
{
    public function __construct(private SettingsBridgeStatus $bridge) {}

    /**
     * List unmet prerequisites, including transitive setting dependencies.
     *
     * @param  Closure(string): mixed  $value
     * @param  list<string>  $visited
     * @return list<string>
     */
    public function messages(SettingDefinition $definition, Closure $value, array $visited = []): array
    {
        if (in_array($definition->key, $visited, true)
            || ($definition->requirementsWhen !== null && $value($definition->key) !== $definition->requirementsWhen)) {
            return [];
        }

        return array_values(array_unique([
            ...$this->settingMessages($definition, $value, [...$visited, $definition->key]),
            ...$this->deploymentMessages($definition),
        ]));
    }

    /**
     * Explain how to enable conditions in the proposed settings state.
     *
     * @param  Closure(string): mixed  $value
     * @param  list<string>  $visited
     * @return list<string>
     */
    private function settingMessages(SettingDefinition $definition, Closure $value, array $visited): array
    {
        $definitions = SettingsDefinitions::all();
        $requirements = $definition->requires;
        if ($definition->dependsOn !== null) {
            $requirements[$definition->dependsOn] = true;
        }

        $messages = [];
        foreach ($requirements as $key => $expected) {
            $dependency = $definitions[$key];
            if ($value($key) === $expected) {
                array_push($messages, ...$this->messages($dependency, $value, $visited));

                continue;
            }
            $messages[] = $expected === true
                ? __('Enable :setting to use this setting.', ['setting' => __($dependency->label)])
                : __('Set :setting to :value to use this setting.', [
                    'setting' => __($dependency->label),
                    'value' => __($dependency->choiceLabels[(string) $expected] ?? (string) $expected),
                ]);
        }

        return $messages;
    }

    /**
     * Explain missing deployment configuration or capabilities advertised by TFS.
     *
     * @return list<string>
     */
    private function deploymentMessages(SettingDefinition $definition): array
    {
        $messages = [];
        foreach ($definition->requiresDeployment as $path => $message) {
            $current = config($path);
            if (blank($current) || $current === false) {
                $messages[] = __($message);
            }
        }
        foreach ($definition->bridgeOperations as $operation) {
            $issue = $this->bridge->issue($operation);
            if ($issue !== null) {
                $messages[] = $issue;
            }
        }

        return $messages;
    }
}
