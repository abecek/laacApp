<?php

declare(strict_types=1);

namespace App\Application\Localization;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Cookie\QueueingFactory;

final readonly class PublicLocaleCookie
{
    public function __construct(
        private QueueingFactory $cookies,
        private Repository $config,
    ) {}

    /**
     * Persist a server-validated locale as an encrypted, HTTP-only preference cookie.
     */
    public function queue(string $locale): void
    {
        $this->cookies->queue(
            $this->name(),
            $locale,
            $this->minutes(),
            '/',
            null,
            null,
            true,
            false,
            $this->sameSite(),
        );
    }

    public function name(): string
    {
        return (string) $this->config->get('public-localization.cookie.name', 'laac_locale');
    }

    private function minutes(): int
    {
        return max(1, (int) $this->config->get('public-localization.cookie.minutes', 525600));
    }

    private function sameSite(): string
    {
        return (string) $this->config->get('public-localization.cookie.same_site', 'lax');
    }
}
