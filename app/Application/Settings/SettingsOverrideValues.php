<?php

declare(strict_types=1);

namespace App\Application\Settings;

use InvalidArgumentException;
use JsonException;
use SensitiveParameter;

/**
 * @phpstan-type SettingStatus array{
 *     source: string, value: mixed, default: mixed, inherited: mixed,
 *     deployed: bool, overridden: bool, configured: bool, deploymentConfigured: bool, secretLength: ?int
 * }
 */
final readonly class SettingsOverrideValues
{
    private const int MAX_STORED_BYTES = 65_535;

    public function __construct(
        private SettingsSnapshot $snapshot,
        private SettingValue $values,
        private SettingCipher $cipher,
    ) {}

    /**
     * Describe the current and inherited values with secret values masked.
     *
     * @return SettingStatus
     *
     * @throws JsonException
     */
    public function describe(SettingDefinition $definition): array
    {
        $state = $this->snapshot->state();
        $raw = $state['overrides'][$definition->key] ?? null;
        $overridden = $raw !== null;
        $deployed = $this->isDeployed($definition);
        $base = $this->deployment($definition);
        $status = [
            'source' => $overridden ? 'Override' : ($deployed ? 'Deployment' : 'LAAC default'),
            'deployed' => $deployed,
            'overridden' => $overridden,
        ];
        if ($definition->isSecret()) {
            return $status + $this->describeSecret($definition, $base, $deployed, $raw);
        }

        $default = $this->default($definition);

        return $status + [
            'value' => $this->displayedValue($definition, $raw),
            'default' => $default,
            'inherited' => $deployed ? $base : $default,
            'configured' => false,
            'deploymentConfigured' => false,
            'secretLength' => null,
        ];
    }

    public function effective(SettingDefinition $definition, #[SensitiveParameter] ?string $raw): mixed
    {
        if ($raw !== null) {
            return $this->values->readStored($definition, $this->decode($definition, $raw));
        }

        return $this->isDeployed($definition) ? $this->deployment($definition) : $this->default($definition);
    }

    /** Resolve saved options on the server without sending the underlying value to the form. */
    public function saved(SettingDefinition $definition): mixed
    {
        return $this->effective($definition, $this->snapshot->state()['overrides'][$definition->key] ?? null);
    }

    public function defaultOverride(SettingDefinition $definition): ?string
    {
        if ($definition->isSecret()) {
            throw new InvalidArgumentException('Secrets can use the deployment value or a new value.');
        }

        return $this->isDeployed($definition) ? $this->encode($definition, $this->default($definition)) : null;
    }

    /**
     * Copy a configured secret without sending its plaintext to the browser.
     *
     * @throws InvalidArgumentException If there is no usable deployment secret.
     * @throws JsonException If the encrypted payload cannot be encoded.
     */
    public function copyDeploymentOverride(SettingDefinition $definition): string
    {
        $base = $this->deployment($definition);
        if (! $definition->isSecret() || ! $this->isDeployed($definition) || ! is_string($base)) {
            throw new InvalidArgumentException('There is no deployment secret to copy.');
        }

        return $this->encode($definition, $this->values->normalize($definition, $base));
    }

    public function encode(SettingDefinition $definition, #[SensitiveParameter] mixed $value): string
    {
        $raw = $definition->isSecret() ? $this->cipher->encrypt($definition->key, (string) $value)
            : json_encode($this->values->forStorage($definition, $value), JSON_THROW_ON_ERROR);

        $this->checkSize($raw);

        return $raw;
    }

    private function decode(SettingDefinition $definition, #[SensitiveParameter] string $raw): mixed
    {
        return $definition->isSecret() ? $this->cipher->decrypt($definition->key, $raw)
            : json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    }

    /** Validate CSV quantities while retaining the original encrypted payload. */
    public function normalizeRaw(SettingDefinition $definition, #[SensitiveParameter] string $raw): string
    {
        $this->checkSize($raw);
        $value = $this->decode($definition, $raw);
        if ($definition->isDuration() || $definition->isSize()) {
            return $this->encode($definition, $value);
        }
        if ($this->values->normalize($definition, $value) !== $value) {
            throw new InvalidArgumentException('Use the stored JSON type and format for this setting.');
        }

        return $raw;
    }

    /**
     * Expose secret presence, length and copy availability without returning either source value.
     *
     * @return array{
     *     value: null, default: null, inherited: null, configured: bool, deploymentConfigured: bool, secretLength: ?int
     * }
     */
    private function describeSecret(
        SettingDefinition $definition,
        #[SensitiveParameter] mixed $base,
        bool $deployed,
        #[SensitiveParameter] ?string $raw,
    ): array {
        return [
            'value' => null,
            'default' => null,
            'inherited' => null,
            'configured' => $raw !== null || filled($base),
            'deploymentConfigured' => $deployed && filled($base),
            'secretLength' => $this->getSecretLength($definition, $base, $raw),
        ];
    }

    /** Keep the settings editor available for recovery if an override cannot be decrypted. */
    private function getSecretLength(
        SettingDefinition $definition,
        #[SensitiveParameter] mixed $base,
        #[SensitiveParameter] ?string $raw,
    ): ?int {
        if ($raw === null) {
            return is_string($base) ? mb_strlen($base) : null;
        }

        try {
            return mb_strlen($this->cipher->decrypt($definition->key, $raw));
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function checkSize(#[SensitiveParameter] string $raw): void
    {
        if (strlen($raw) > self::MAX_STORED_BYTES) {
            throw new InvalidArgumentException('The stored setting must be smaller than 64 KiB.');
        }
    }

    private function default(SettingDefinition $definition): mixed
    {
        $raw = $this->snapshot->state()['defaults'][$definition->key] ?? null;

        $value = $raw === null ? $definition->default : json_decode($raw, true, 16, JSON_THROW_ON_ERROR);

        return $this->values->readStored($definition, $value);
    }

    /** Keep a saved deployment draft distinct from the active Laravel configuration. */
    private function displayedValue(SettingDefinition $definition, ?string $raw): mixed
    {
        return $definition->deploymentOnly ? $this->effective($definition, $raw) : config($definition->path);
    }

    private function deployment(SettingDefinition $definition): mixed
    {
        if ($definition->deploymentOnly) {
            $value = config('settings.deployment_values.'.$definition->key);

            return $value ?? ($definition->isSelect() && $definition->default === 'null' ? 'null' : null);
        }

        return app('config')->deploymentValue($definition);
    }

    public function isDeployed(SettingDefinition $definition): bool
    {
        return (bool) config('settings.deployment.'.$definition->key, false);
    }
}
