<?php

declare(strict_types=1);

namespace App\Application\Localization;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final class PublicLocaleRegistry
{
    /**
     * @var array<string, array{name: string, short_name: string, html_language: string, flag: string}>
     */
    private array $locales;

    private string $defaultLocale;

    private string $fallbackLocale;

    public function __construct(Repository $config)
    {
        $definitions = $config->get('public-localization.definitions');

        if (! is_array($definitions)) {
            throw new InvalidArgumentException('Public localization requires at least one configured locale.');
        }

        $enabled = $this->normalizedEnabledLocales($config->get('public-localization.enabled'));
        $this->locales = $this->selectedDefinitions($enabled, $definitions);
        $this->defaultLocale = $this->configuredLocale($config, 'default');
        $this->fallbackLocale = $this->configuredLocale($config, 'fallback');
    }

    /**
     * @return list<string>
     */
    private function normalizedEnabledLocales(mixed $configuredLocales): array
    {
        if (! is_array($configuredLocales) || $configuredLocales === []) {
            throw new InvalidArgumentException('Public localization requires at least one configured locale.');
        }

        return array_values(array_unique(array_map(
            static fn (mixed $locale): string => is_string($locale) ? strtolower(trim($locale)) : '',
            $configuredLocales,
        )));
    }

    /**
     * @param  list<string>  $enabled
     * @param  array<mixed>  $definitions
     * @return array<string, array{name: string, short_name: string, html_language: string, flag: string}>
     */
    private function selectedDefinitions(array $enabled, array $definitions): array
    {
        $selectedDefinitions = [];

        foreach ($enabled as $locale) {
            if ($locale === '' || ! isset($definitions[$locale]) || ! is_array($definitions[$locale])) {
                throw new InvalidArgumentException("Unsupported public locale [{$locale}].");
            }

            /** @var array{name: string, short_name: string, html_language: string, flag: string} $definition */
            $definition = $definitions[$locale];
            $selectedDefinitions[$locale] = $definition;
        }

        return $selectedDefinitions;
    }

    /**
     * Return enabled locale metadata in configured order.
     *
     * @return array<string, array{name: string, short_name: string, html_language: string, flag: string}>
     */
    public function all(): array
    {
        return $this->locales;
    }

    /**
     * Return the configured locale codes used in public URLs.
     *
     * @return list<string>
     */
    public function codes(): array
    {
        return array_keys($this->locales);
    }

    public function default(): string
    {
        return $this->defaultLocale;
    }

    public function fallback(): string
    {
        return $this->fallbackLocale;
    }

    public function supports(?string $locale): bool
    {
        return $locale !== null && isset($this->locales[$locale]);
    }

    public function isDefault(string $locale): bool
    {
        return $locale === $this->defaultLocale;
    }

    /**
     * Resolve display and HTML metadata for an enabled locale.
     *
     * @return array{name: string, short_name: string, html_language: string, flag: string}
     */
    public function get(string $locale): array
    {
        if (! $this->supports($locale)) {
            throw new InvalidArgumentException("Unsupported public locale [{$locale}].");
        }

        return $this->locales[$locale];
    }

    /**
     * Build the route constraint from known literal locale codes.
     */
    public function routePattern(): string
    {
        return implode('|', array_map(
            static fn (string $locale): string => preg_quote($locale, '/'),
            $this->codes(),
        ));
    }

    private function configuredLocale(Repository $config, string $key): string
    {
        $locale = $config->get("public-localization.{$key}");

        if (! is_string($locale) || ! $this->supports($locale)) {
            throw new InvalidArgumentException("The public {$key} locale must be enabled.");
        }

        return $locale;
    }
}
