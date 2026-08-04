<?php

declare(strict_types=1);

namespace Laac\ExampleGameDriver;

use App\Application\GameDriver\GameDriverRegistry;
use Illuminate\Support\ServiceProvider;

final class ExampleGameDriverServiceProvider extends ServiceProvider
{
    /** Register through the same public registry used by independently distributed community packages. */
    public function boot(GameDriverRegistry $registry): void
    {
        $registry->register(
            'example',
            static fn (string $profile): ExampleGameDriver => new ExampleGameDriver($profile),
        );
    }
}
