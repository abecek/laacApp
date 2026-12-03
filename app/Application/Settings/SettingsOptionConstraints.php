<?php

declare(strict_types=1);

namespace App\Application\Settings;

use Closure;
use Illuminate\Validation\ValidationException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class SettingsOptionConstraints
{
    public function __construct(private SettingsOptions $options) {}

    /**
     * @param  list<string>  $changed
     * @param  Closure(string): mixed  $value
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function validate(array $changed, Closure $value, bool $preparingDeployment = false): void
    {
        foreach (SettingsDefinitions::all() as $definition) {
            if ($this->needsValidation($definition, $changed)) {
                $this->validateField($definition, $changed, $value, $preparingDeployment);
            }
        }
    }

    /** @param list<string> $changed */
    private function needsValidation(SettingDefinition $definition, array $changed): bool
    {
        return $definition->isSelect() && (in_array($definition->key, $changed, true)
            || in_array($definition->optionsFrom, $changed, true));
    }

    /**
     * @param  list<string>  $changed
     * @param  Closure(string): mixed  $value
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    private function validateField(
        SettingDefinition $definition,
        array $changed,
        Closure $value,
        bool $preparing,
    ): void {
        $key = $definition->key;
        $candidate = $value($key);
        if ($definition->multiSelect) {
            if ($definition->allowEmptySelection && $candidate === []) {
                return;
            }

            $selected = SettingsOptions::listValues($candidate);
            $this->validateMultiple($key, $selected);
            $this->validateOptions($definition, $selected, $value);

            return;
        }

        if ($key === SettingsOptions::RECOVERY_ID && in_array(SettingsOptions::RECOVERY_KEYS, $changed, true)) {
            $this->validateRecoveryRing($definition, $value);
        }

        if (! $this->optionalEmpty($definition, $candidate, $value, $preparing)) {
            $this->validateOptions(
                $definition,
                is_int($candidate) || is_string($candidate) ? [(string) $candidate] : [''],
                $value,
            );
        }
    }

    /** @param Closure(string): mixed $value */
    private function validateRecoveryRing(SettingDefinition $definition, Closure $value): void
    {
        if (filled($value(SettingsOptions::RECOVERY_KEYS)) && $this->options->forField($definition, $value) === []) {
            throw ValidationException::withMessages([
                SettingsOptions::RECOVERY_KEYS => 'Enter a valid recovery lookup key ring.',
            ]);
        }
    }

    /** @param list<string> $selected */
    private function validateMultiple(string $key, array $selected): void
    {
        if ($selected === [] || count($selected) !== count(array_unique($selected))) {
            throw ValidationException::withMessages([$key => 'Choose at least one option without duplicates.']);
        }

        if ($key === 'DEPLOYMENT_DEVELOPMENT_XDEBUG_MODE' && count($selected) > 1
            && in_array('off', $selected, true)) {
            throw ValidationException::withMessages([$key => 'Xdebug mode off cannot be combined with other modes.']);
        }
    }

    /**
     * @param  list<string>  $selected
     * @param  Closure(string): mixed  $value
     */
    private function validateOptions(SettingDefinition $definition, array $selected, Closure $value): void
    {
        $options = $this->options->forField($definition, $value);
        if ($options === null) {
            if (preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/D', $selected[0]) === 1) {
                return;
            }
        } elseif (array_diff($selected, array_keys($options)) === []) {
            return;
        }

        $message = $definition->optionsFrom === null
            ? 'Choose an available option.'
            : 'Choose an option available for the selected setting.';
        throw ValidationException::withMessages([$definition->key => $message]);
    }

    /**
     * @param  Closure(string): mixed  $value
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    private function optionalEmpty(
        SettingDefinition $definition,
        mixed $candidate,
        Closure $value,
        bool $preparing,
    ): bool {
        if ($definition->key === SettingsOptions::RECOVERY_ID && ($candidate === '' || $candidate === null)) {
            return ! $preparing || ! filled($value(SettingsOptions::RECOVERY_KEYS));
        }

        return $candidate === null && $definition->default === null;
    }
}
