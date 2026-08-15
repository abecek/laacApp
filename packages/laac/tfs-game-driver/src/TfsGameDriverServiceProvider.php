<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\GameDriverRegistry;
use Illuminate\Support\ServiceProvider;

final class TfsGameDriverServiceProvider extends ServiceProvider
{
    /** Register the stable `tfs` key without accepting an implementation class from environment input. */
    public function boot(GameDriverRegistry $registry): void
    {
        $container = $this->app;
        $registry->register(
            'tfs',
            static fn (string $profile): TfsGameDriver => new ($profile === TfsCharacterSchemaProfile::NEKIRO_1586
                ? NekiroTfsGameDriver::class
                : TfsGameDriver::class)(
                    $profile,
                    $container,
                    new TfsWriteFailureClassifier,
                    new TfsAccountImportReader,
                    new TfsAccountIdentityPolicy,
                ),
        );
    }
}
