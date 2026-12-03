<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Application\Account\RecoveryKeyLookupConfiguration;
use App\Application\Auth\PublicPhoneCatalog;
use App\Application\GameDriver\GameDriverRegistry;
use App\Support\Duration;
use Closure;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;
use SensitiveParameter;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class SettingsOptions
{
    public const array LOG_LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    public const string RECOVERY_ID = 'DEPLOYMENT_RECOVERY_KEYS_ACTIVE_KEY_ID';

    public const string RECOVERY_KEYS = 'DEPLOYMENT_RECOVERY_KEYS_KEYS';

    public function __construct(
        private Repository $config,
        private SettingValue $values,
        private GameDriverRegistry $drivers,
        private RecoveryKeyLookupConfiguration $recovery,
        private PublicPhoneCatalog $countries,
    ) {}

    /**
     * Resolve choices against a settings draft. An undeclared profile list allows custom identifiers.
     *
     * @param  Closure(string): mixed  $value
     * @return array<int|string, string>|null
     */
    public function forField(SettingDefinition $definition, Closure $value): ?array
    {
        $source = $definition->optionsSource;
        $parent = $definition->optionsFrom;
        $input = $parent === null ? null : $value($parent);
        if ($source !== null && str_starts_with($source, 'config:')) {
            return $this->labels(array_keys($this->configured(substr($source, 7))), $definition);
        }

        if ($source === 'countries') {
            return $this->countries->countryOptions();
        }

        if ($source === 'public-locales') {
            return $this->publicLocales($parent === null ? null : self::listValues($input));
        }

        $options = match ($source) {
            'application-locales' => $this->applicationLocales(),
            'faker-locales' => $this->fakerLocales(),
            'game-drivers' => ['null', ...$this->drivers->registeredKeys()],
            'game-profiles' => $this->gameProfiles($input),
            'setting-list' => $parent === null ? [] : $this->settingList($parent, $input),
            'private-disks' => $this->privateDisks(),
            'stack-channels' => array_keys(array_diff_key($this->configured('logging.channels'), ['stack' => true])),
            'recovery-keys' => $this->recoveryIds($input),
            'session-drivers' => [
                'file', 'cookie', 'database', 'redis', 'memcached', 'dynamodb', 'array', 'null', 'apc',
                ...array_keys($this->configured('settings.extra_session_drivers')),
            ],
            default => $definition->choices,
        };

        return $options === null ? null : $this->labels($options, $definition);
    }

    /** @return list<string> */
    public static function listValues(mixed $value): array
    {
        $items = is_array($value) ? $value : (is_string($value) ? explode(',', $value) : []);

        return array_values(array_filter(array_map(
            static fn (mixed $item): string => is_int($item) || is_string($item) ? trim((string) $item) : '',
            $items,
        ), static fn (string $item): bool => $item !== ''));
    }

    /** @param list<string>|null $enabled
     * @return array<int|string, string>
     */
    private function publicLocales(?array $enabled): array
    {
        $options = [];
        foreach ($this->configured('public-localization.definitions') as $locale => $definition) {
            $name = is_array($definition) ? ($definition['name'] ?? null) : null;
            if (is_string($name) && ($enabled === null || in_array((string) $locale, $enabled, true))) {
                $options[$locale] = $name;
            }
        }

        return $options;
    }

    /** @return list<string> */
    private function settingList(string $key, mixed $value): array
    {
        try {
            return self::listValues($this->values->normalize(SettingsDefinitions::all()[$key], $value));
        } catch (InvalidArgumentException) {
            return [];
        }
    }

    /** @return list<string>|null */
    private function gameProfiles(mixed $driver): ?array
    {
        return match ($driver) {
            'null', null => ['auto'],
            default => is_string($driver) ? $this->drivers->registeredProfiles($driver) : [],
        };
    }

    /** @return list<int|string> */
    private function recoveryIds(#[SensitiveParameter] mixed $value): array
    {
        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        try {
            return array_keys($this->recovery->parseKeys($value));
        } catch (InvalidArgumentException) {
            return [];
        }
    }

    /** @return list<int|string> */
    private function privateDisks(): array
    {
        return array_keys(array_filter(
            $this->configured('filesystems.disks'),
            static fn (mixed $disk, int|string $name): bool => is_array($disk) && $name !== 'public'
                && ($disk['visibility'] ?? null) !== 'public',
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /** @return array<int|string, mixed> */
    private function configured(string $path): array
    {
        $value = $this->config->get($path);

        return is_array($value) ? $value : [];
    }

    /** @return list<string> */
    private function applicationLocales(): array
    {
        $entries = [
            'en',
            ...array_map(basename(...), glob(lang_path('/*'), GLOB_ONLYDIR) ?: []),
            ...array_map(
                static fn (string $file): string => basename($file, '.json'),
                glob(lang_path('/*.json')) ?: [],
            ),
        ];

        return array_values(array_unique(array_diff($entries, ['vendor'])));
    }

    /** @return list<string> */
    private function fakerLocales(): array
    {
        $path = InstalledVersions::isInstalled('fakerphp/faker')
            ? InstalledVersions::getInstallPath('fakerphp/faker')
            : null;
        $directories = $path === null ? [] : (glob($path.'/src/Faker/Provider/*', GLOB_ONLYDIR) ?: []);

        return array_values(array_unique(['en_US', ...array_map(basename(...), $directories)]));
    }

    /**
     * @param  list<int|string>  $values
     * @return array<int|string, string>
     */
    private function labels(array $values, SettingDefinition $definition): array
    {
        $labels = [];
        foreach ($values as $value) {
            $labels[$value] = $definition->choiceLabels[(string) $value]
                ?? ($definition->type === 'duration' ? Duration::compact((int) $value, $definition->unit ?? 's')
                    : (string) $value);
        }

        return $labels;
    }
}
