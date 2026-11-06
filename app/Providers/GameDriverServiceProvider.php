<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\GameDriver\Contracts\GameCharacterProjectionWriterInterface;
use App\Application\GameDriver\Contracts\GameOnlineProjectionWriterInterface;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\GameHighscoreRegistry;
use App\Infrastructure\GameDriver\DatabaseGameCharacterProjectionWriter;
use App\Infrastructure\GameDriver\DatabaseGameOnlineProjectionWriter;
use Illuminate\Support\ServiceProvider;

class GameDriverServiceProvider extends ServiceProvider
{
    /** Register the stable core extension points before discovered driver packages boot. */
    public function register(): void
    {
        $this->app->singleton(GameDriverRegistry::class);
        $this->app->singleton(GameHighscoreRegistry::class);
        $this->app->bind(
            GameCharacterProjectionWriterInterface::class,
            DatabaseGameCharacterProjectionWriter::class,
        );
        $this->app->bind(
            GameOnlineProjectionWriterInterface::class,
            DatabaseGameOnlineProjectionWriter::class,
        );
    }
}
