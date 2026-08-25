<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\GameDriverRegistry;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\ServiceProvider;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSchemaProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsGameDriver;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsPublicVocationPolicy;

final class TfsGameDriverServiceProvider extends ServiceProvider
{
    /** Register the stable `tfs` key without accepting an implementation class from environment input. */
    public function boot(GameDriverRegistry $registry): void
    {
        $container = $this->app;
        $registry->register(
            'tfs',
            static function (string $profile) use ($container): TfsGameDriver {
                if ($profile === NekiroTfsCharacterSchemaProfile::KEY) {
                    $configuration = $container->make(Repository::class);
                    $prefix = 'game-vocations.profiles.'.$profile;
                    $catalogPath = $configuration->get($prefix.'.catalog_path', '');
                    $aliases = $configuration->get($prefix.'.public_aliases', []);

                    if (! is_array($aliases)) {
                        $aliases = ['invalid_configuration' => null];
                    }

                    $vocations = new TfsVocationCatalog(is_string($catalogPath) ? $catalogPath : '');
                    $schema = new NekiroTfsCharacterSchemaProfile;
                    $publicVocations = new NekiroTfsPublicVocationPolicy($vocations, $aliases);
                    $characterReader = new TfsCharacterBulkReader($schema, $publicVocations);

                    return new NekiroTfsGameDriver(
                        $profile,
                        $container,
                        new TfsWriteFailureClassifier,
                        new TfsAccountImportReader,
                        new TfsAccountIdentityPolicy,
                        $schema,
                        $publicVocations,
                        $characterReader,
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
