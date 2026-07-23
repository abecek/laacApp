<?php

declare(strict_types=1);

namespace App\Application\Security;

use Illuminate\Contracts\Config\Repository;

final readonly class TurnstileWidgetLanguage
{
    public function __construct(
        private Repository $config,
    ) {}

    /**
     * Map an active LAAC locale to an explicit Cloudflare-supported widget language.
     */
    public function resolve(string $locale): string
    {
        $languageMap = $this->config->get('human-challenge.turnstile.language_map', []);
        $normalizedLocale = strtolower(trim($locale));

        if (is_array($languageMap)) {
            $mappedLanguage = $languageMap[$normalizedLocale] ?? null;

            if (is_string($mappedLanguage) && $this->isValid($mappedLanguage)) {
                return strtolower(trim($mappedLanguage));
            }
        }

        $fallback = (string) $this->config->get('human-challenge.turnstile.language_fallback', 'en');

        return $this->isValid($fallback) ? strtolower(trim($fallback)) : 'en';
    }

    private function isValid(string $language): bool
    {
        return preg_match('/^[a-z]{2,3}(?:-[a-z]{2})?$/i', trim($language)) === 1;
    }
}
