<?php

declare(strict_types=1);

namespace App\Application\Content;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class ContentPublicationConfiguration
{
    private const int MIN_BATCH_SIZE = 1;

    private const int MAX_BATCH_SIZE = 1_000;

    public function __construct(
        private ConfigRepository $config,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->config->get('content.publication.enabled', true);
    }

    public function schedule(): string
    {
        $schedule = $this->config->get('content.publication.schedule');

        return is_string($schedule) && trim($schedule) !== ''
            ? trim($schedule)
            : '*/10 * * * *';
    }

    public function batchSize(): int
    {
        $batchSize = $this->config->get('content.publication.batch_size');

        if (! is_numeric($batchSize)) {
            return 100;
        }

        return min(max((int) $batchSize, self::MIN_BATCH_SIZE), self::MAX_BATCH_SIZE);
    }
}
