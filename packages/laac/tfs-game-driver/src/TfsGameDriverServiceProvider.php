<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\GameDriverRegistry;
use Illuminate\Support\ServiceProvider;
use Laac\TfsGameDriver\Profiles\Legacy\LegacyTfsGameDriver;
use Laac\TfsGameDriver\Profiles\Modern\ModernTfsProfileFactory;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSchemaProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsProfileFactory;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class TfsGameDriverServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/character-creation.php', 'tfs-character-creation');
        $this->publishes([
            __DIR__.'/../config/character-creation.php' => config_path('tfs-character-creation.php'),
            __DIR__.'/../resources/character-templates.example.json' => storage_path(
                'app/private/game-drivers/tfs/nekiro-1.5-8.6/character-templates.json',
            ),
            __DIR__.'/../resources/character-templates.four-vocations.example.json' => storage_path(
                'app/private/game-drivers/tfs/nekiro-1.5-8.6/character-templates.four-vocations.json',
            ),
        ], 'tfs-character-creation');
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
        foreach ([TfsAccountSchemaProfile::Tfs142, TfsAccountSchemaProfile::Tfs16] as $schema) {
            $profiles->register(
                $schema->value,
                static fn (): TfsGameDriver => $container->make(ModernTfsProfileFactory::class)->create($schema->value),
                $container->make(TfsHighscoreCatalog::class)->categories(),
            );
        }
        $profiles->register(
            TfsAccountSchemaProfile::Tfs04->value,
            static fn (): TfsGameDriver => $container->make(LegacyTfsGameDriver::class),
            $container->make(TfsHighscoreCatalog::class)->categories(),
        );
        $registry->register(
            'tfs',
            static fn (string $profile): TfsGameDriver => $profiles->resolve($profile) ?? new TfsGameDriver(
                $profile, $container, new TfsWriteFailureClassifier,
                new TfsAccountImportReader, new TfsAccountIdentityPolicy,
            ),
            profiles: $profiles->availableKeys(...),
        );
    }
}
