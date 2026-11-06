<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\GameDriverRegistry;
use Illuminate\Support\ServiceProvider;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSchemaProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsProfileFactory;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class TfsGameDriverServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TfsProfileRegistry::class);
    }

    /** Custom providers may register additional profiles without replacing the stable tfs driver key. */
    public function boot(GameDriverRegistry $registry, TfsProfileRegistry $profiles): void
    {
        $container = $this->app;
        $profiles->register(
            NekiroTfsCharacterSchemaProfile::KEY,
            static fn (): TfsGameDriver => $container->make(NekiroTfsProfileFactory::class)->create(),
            $container->make(TfsHighscoreCatalog::class)->categories(),
        );
        $registry->register(
            'tfs',
            static fn (string $profile): TfsGameDriver => $profiles->resolve($profile) ?? new TfsGameDriver(
                $profile, $container, new TfsWriteFailureClassifier,
                new TfsAccountImportReader, new TfsAccountIdentityPolicy,
            ),
        );
    }
}
