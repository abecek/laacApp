<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class GameOnlineConfiguration
{
    public function __construct(private Repository $config) {}

    /** Reject invalid source bounds and presentation settings before serving requests or running jobs. */
    public function ensureIsValid(): void
    {
        $this->maximumCharacters();
        $this->staleAfterSeconds();
        $this->resultsPerPage();
        $this->chartEnabled();
    }

    /** @throws InvalidArgumentException When the chart flag is not a boolean. */
    public function chartEnabled(): bool
    {
        $enabled = filter_var($this->config->get('game-online.chart_enabled', false), FILTER_VALIDATE_BOOL,
            FILTER_NULL_ON_FAILURE);
        if ($enabled === null) {
            throw new InvalidArgumentException('The online chart enabled flag must be a boolean.');
        }

        return $enabled;
    }

    public function maximumCharacters(): int
    {
        return $this->integer('maximum_characters', 1, 100_000);
    }

    public function staleAfterSeconds(): int
    {
        return $this->integer('stale_after_seconds', 1, 86_400);
    }

    public function resultsPerPage(): int
    {
        $size = $this->integer('results_per_page', 1, 100);

        if (! in_array($size, $this->pageSizeOptions(), true)) {
            throw new InvalidArgumentException('The online page size must be an allowed option.');
        }

        return $size;
    }

    /** @return list<int> */
    public function pageSizeOptions(): array
    {
        $options = $this->config->get('game-online.page_size_options');

        if (! is_array($options) || $options === [] || ! array_is_list($options)) {
            throw new InvalidArgumentException('Online page sizes must be a non-empty list.');
        }

        foreach ($options as $option) {
            if (! is_int($option) || $option < 1 || $option > 100) {
                throw new InvalidArgumentException('Online page sizes must be integers between 1 and 100.');
            }
        }

        return array_values(array_unique($options));
    }

    private function integer(string $key, int $minimum, int $maximum): int
    {
        $value = filter_var($this->config->get('game-online.'.$key), FILTER_VALIDATE_INT);

        if (! is_int($value) || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException('Invalid online configuration: '.$key);
        }

        return $value;
    }
}
