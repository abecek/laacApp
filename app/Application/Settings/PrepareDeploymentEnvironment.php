<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Support\Duration;
use App\Support\FileSize;
use Dotenv\Dotenv;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use Dotenv\Parser\Lines;
use InvalidArgumentException;
use SensitiveParameter;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class PrepareDeploymentEnvironment
{
    public function __construct(
        private SettingsSnapshot $snapshot,
        private SettingsOverrideValues $values,
        private SettingsOptionConstraints $options,
    ) {}

    /**
     * Render the active environment plus saved deployment drafts without editing either source.
     *
     * @throws InvalidArgumentException If the source or any prepared assignment is invalid.
     */
    public function render(#[SensitiveParameter] string $environment): string
    {
        $assignments = $this->assignments();
        if ($assignments === []) {
            throw new InvalidArgumentException('There are no saved deployment drafts.');
        }

        $this->parse($environment);
        $remaining = $assignments;
        $entries = Lines::process(explode("\n", str_replace("\r\n", "\n", $environment)));
        foreach ($entries as &$entry) {
            if (preg_match('/^\h*(?:export\h+)?([A-Z][A-Z0-9_]*)\h*=/', $entry, $matches) === 1
                && isset($assignments[$matches[1]])) {
                $key = $matches[1];
                $entry = $key.'='.$this->literal($assignments[$key]);
                unset($remaining[$key]);
            }
        }
        unset($entry);

        $newEntries = [];
        foreach ($remaining as $key => $value) {
            $newEntries[] = $key.'='.$this->literal($value);
        }
        $candidate = implode("\n", [...$newEntries, ...$entries])."\n";
        $parsed = $this->parse($candidate);
        foreach ($assignments as $key => $value) {
            if (($parsed[$key] ?? '') !== $value) {
                throw new InvalidArgumentException('Cannot encode deployment setting '.$key.' in an environment file.');
            }
        }

        return $candidate;
    }

    /**
     * Use application defaults only when the operator has explicitly staged them.
     *
     * @return array<string, string>
     */
    private function assignments(): array
    {
        $overrides = $this->snapshot->state()['overrides'];
        $assignments = [];
        $drafts = [];
        foreach (SettingsDefinitions::all() as $definition) {
            $raw = $overrides[$definition->key] ?? null;
            if (! $definition->deploymentOnly || $definition->readOnly || $raw === null) {
                continue;
            }
            $drafts[] = $definition->key;
            $this->values->normalizeRaw($definition, $raw);
            $value = $this->values->effective($definition, $raw);
            $key = $definition->envKey();
            $unit = $definition->unit ?? 's';
            $assignments[$key] = match (true) {
                $definition->isDuration() && is_int($value) => Duration::compact($value, $unit),
                $definition->isSize() && is_int($value) => FileSize::compact($value),
                $value === true => 'true',
                $value === false => 'false',
                $value === null => 'null',
                is_string($value), is_int($value) => $this->environmentString($definition, (string) $value),
                default => throw new InvalidArgumentException('Invalid deployment value for '.$key.'.'),
            };
        }

        $definitions = SettingsDefinitions::all();
        $this->options->validate(
            $drafts,
            fn (string $key): mixed => $this->values->effective($definitions[$key], $overrides[$key] ?? null),
            preparingDeployment: true,
        );

        return $assignments;
    }

    /** Keep configured option names like null as strings when Laravel reads the candidate. */
    private function environmentString(SettingDefinition $definition, #[SensitiveParameter] string $value): string
    {
        $reserved = ['true', '(true)', 'false', '(false)', 'empty', '(empty)', 'null', '(null)'];
        if ($definition->isSelect() && in_array(strtolower($value), $reserved, true)) {
            return "'".$value."'";
        }

        return $value;
    }

    private function literal(#[SensitiveParameter] string $value): string
    {
        if (preg_match('/^[a-zA-Z0-9._:\/-]+$/D', $value) === 1) {
            return $value;
        }
        if (! str_contains($value, "'")) {
            return "'".$value."'";
        }

        return '"'.addcslashes($value, '\\"$').'"';
    }

    /** @return array<string, string|null> */
    private function parse(#[SensitiveParameter] string $environment): array
    {
        try {
            return Dotenv::parse($environment);
        } catch (DotenvException) {
            throw new InvalidArgumentException('The environment file contains an invalid assignment.');
        }
    }
}
