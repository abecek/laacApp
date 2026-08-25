<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\GameDriverRegistry;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\ServiceProvider;

final class TfsGameDriverServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TfsVocationCatalog::class);
    }

    /** Register the stable `tfs` key without accepting an implementation class from environment input. */
    public function boot(GameDriverRegistry $registry): void
    {
        $container = $this->app;
        $registry->register(
            'tfs',
            static function (string $profile) use ($container): TfsGameDriver {
                if ($profile === TfsCharacterSchemaProfile::NEKIRO_1586) {
                    $vocations = $container->make(TfsVocationCatalog::class);
                    $aliases = $container->make(Repository::class)->get('game-vocations.public_aliases', []);

                    if (! is_array($aliases)) {
                        $aliases = [];
                    }

                    return new NekiroTfsGameDriver(
                        $profile,
                        $container,
                        new TfsWriteFailureClassifier,
                        new TfsAccountImportReader,
                        new TfsAccountIdentityPolicy,
                        $vocations,
                        new NekiroTfsPublicVocationPolicy($vocations, $aliases),
                    );
                }

                return new TfsGameDriver(
                    $profile,
                    $container,
                    new TfsWriteFailureClassifier,
                    new TfsAccountImportReader,
                    new TfsAccountIdentityPolicy,
                );
            },
        );
    }
}
