<?php

declare(strict_types=1);

namespace App\Infrastructure\Settings;

use App\Application\Settings\SettingDefinition;
use App\Application\Settings\SettingsDefinitions;
use App\Application\Settings\SettingsSnapshot;
use Closure;
use Illuminate\Config\Repository;
use Illuminate\Support\Arr;
use Illuminate\Support\ConfigurationUrlParser;

/**
 * Keep config:cache and Laravel bootstrap on deployment configuration. Managed
 * values are resolved lazily against the snapshot for the current request/job.
 */
/** @SuppressWarnings("PHPMD.StaticAccess") */
final class SettingsConfigRepository extends Repository
{
    /** @var array<string, SettingDefinition> */
    private array $fields = [];

    /** @var array<string, array<string, SettingDefinition>> */
    private array $groups = [];

    /** @var array<string, true> */
    private array $local = [];

    private bool $enabled = false;

    /**
     * @param  array<string, mixed>  $items
     * @param  Closure(): SettingsSnapshot  $snapshot
     */
    public function __construct(array $items, private readonly Closure $snapshot)
    {
        parent::__construct($items);
        foreach (SettingsDefinitions::all() as $definition) {
            if ($definition->deploymentOnly) {
                continue;
            }
            $this->fields[$definition->path] = $definition;
            $parts = explode('.', $definition->path);
            array_pop($parts);
            while ($parts !== []) {
                $this->groups[implode('.', $parts)][$definition->path] = $definition;
                array_pop($parts);
            }
        }
    }

    public function enable(): void
    {
        $this->enabled = true;
    }

    public function get($key, $default = null): mixed
    {
        if (is_array($key)) {
            return $this->getMany($key);
        }

        if (is_string($key) && isset($this->fields[$key])) {
            return $this->enabled ? $this->resolve($this->fields[$key], $default)
                : $this->deploymentValue($this->fields[$key], $default);
        }

        if ($this->enabled && is_string($key)) {
            if ($key === 'game-worlds.worlds') {
                return $this->worlds($default);
            }
            if (isset($this->groups[$key])) {
                return $this->group($key, $default);
            }
        }

        return parent::get($key, $default);
    }

    public function getMany($keys): array
    {
        $values = [];
        foreach ($keys as $key => $default) {
            if (is_int($key)) {
                [$key, $default] = [$default, null];
            }

            $values[$key] = $this->get($key, $default);
        }

        return $values;
    }

    public function set($key, $value = null): void
    {
        parent::set($key, $value);
        foreach (is_array($key) ? array_keys($key) : [$key] as $path) {
            foreach (array_keys($this->groups[$path] ?? []) as $child) {
                $this->local[$child] = true;
            }
            if (isset($this->fields[$path])) {
                $this->local[$path] = true;
            }
        }
    }

    public function deploymentValue(SettingDefinition $definition, mixed $default = null): mixed
    {
        if (str_starts_with($definition->path, 'mail.mailers.smtp.')) {
            $smtp = $this->smtpDeployment();
            if ($smtp !== null) {
                return $smtp[substr($definition->path, strlen('mail.mailers.smtp.'))] ?? $default;
            }
        }

        return parent::get('settings.durations.'.$definition->key, parent::get($definition->path, $default));
    }

    private function group(string $key, mixed $default): mixed
    {
        $value = parent::get($key, $default);
        if (! is_array($value)) {
            return $value;
        }

        if ($key === 'mail.mailers.smtp') {
            $value = $this->smtpDeployment() ?? $value;
        }
        if ($key === 'mail' || $key === 'mail.mailers') {
            Arr::set($value, $key === 'mail' ? 'mailers.smtp' : 'smtp', $this->group('mail.mailers.smtp', null));
        }
        foreach ($this->groups[$key] as $path => $definition) {
            Arr::set($value, substr($path, strlen($key) + 1), $this->resolve($definition));
        }

        return $value;
    }

    /** @return array<string, mixed>|null */
    private function smtpDeployment(): ?array
    {
        $config = parent::get('mail.mailers.smtp');
        if (! is_array($config) || ! isset($config['url'])) {
            return null;
        }

        $config = array_replace($config, (new ConfigurationUrlParser)->parseConfiguration($config));
        unset($config['url']);
        $transport = Arr::pull($config, 'driver');
        $config['transport'] = $transport === 'smtps' ? 'smtp' : ($transport ?? $config['transport']);
        if (in_array($transport, ['smtp', 'smtps'], true)) {
            $config['scheme'] ??= $transport;
        }

        return $config;
    }

    private function resolve(SettingDefinition $definition, mixed $default = null): mixed
    {
        if (isset($this->local[$definition->path])) {
            return parent::get($definition->path, $default);
        }

        $deployed = (bool) parent::get('settings.deployment.'.$definition->key, false);

        return ($this->snapshot)()->value($definition, $this->deploymentValue($definition, $default), $deployed);
    }

    private function worlds(mixed $fallback): mixed
    {
        $worlds = parent::get('game-worlds.worlds', $fallback);
        $key = parent::get('game-worlds.default');
        $snapshot = ($this->snapshot)()->state();
        $nameOverridden = isset($snapshot['overrides']['GAME_WORLD_PUBLIC_CHARACTER_INFO_WORLD_NAME']);
        if ($nameOverridden && is_array($worlds) && is_string($key) && is_array($worlds[$key] ?? null)) {
            $worlds[$key]['name'] = $this->get('game-worlds.name');
        }

        return $worlds;
    }
}
