<?php

declare(strict_types=1);

namespace App\Application\Content;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class SitemapConfiguration
{
    public function __construct(
        private ConfigRepository $config,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->config->get('content.sitemap.enabled', true);
    }

    public function schedule(): string
    {
        $schedule = $this->config->get('content.sitemap.schedule');

        return is_string($schedule) && trim($schedule) !== '' ? trim($schedule) : '0 2 * * *';
    }

    public function outputPath(): string
    {
        $path = $this->config->get('content.sitemap.output_path');

        return is_string($path) && trim($path) !== '' ? trim($path) : public_path('sitemap.xml');
    }

    public function publicUrl(): string
    {
        $applicationUrl = $this->config->get('app.url');
        $baseUrl = is_string($applicationUrl) && trim($applicationUrl) !== ''
            ? rtrim(trim($applicationUrl), '/')
            : 'http://localhost';

        return $baseUrl.'/sitemap.xml';
    }
}
