<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Infrastructure\Settings\SettingsStore;

final class SettingsSnapshot
{
    /** @var array{revision: int, defaults: array<string, string>, overrides: array<string, string>}|null */
    private ?array $state = null;

    public function __construct(
        private readonly SettingsStore $store,
        private readonly SettingCipher $cipher,
        private readonly SettingValue $values,
    ) {}

    /** @return array{revision: int, defaults: array<string, string>, overrides: array<string, string>} */
    public function state(): array
    {
        if ($this->state !== null) {
            return $this->state;
        }

        $state = $this->store->read();
        if ($state['revision'] > 0) {
            $this->state = $state;
        }

        return $state;
    }

    public function clear(): void
    {
        $this->state = null;
    }

    public function value(SettingDefinition $definition, mixed $deployment, bool $deployed): mixed
    {
        $state = $this->state();
        $raw = $state['overrides'][$definition->key] ?? null;
        if ($raw !== null) {
            return $definition->isSecret() ? $this->cipher->decrypt($definition->key, $raw)
                : $this->values->readStored($definition, json_decode($raw, true, 16, JSON_THROW_ON_ERROR));
        }

        if ($deployed) {
            return $deployment;
        }

        $default = $state['defaults'][$definition->key] ?? null;

        return $default === null ? $deployment
            : $this->values->readStored($definition, json_decode($default, true, 16, JSON_THROW_ON_ERROR));
    }
}
