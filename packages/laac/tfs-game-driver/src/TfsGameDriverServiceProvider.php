<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\GameOnlineConfiguration;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\ServiceProvider;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSchemaProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsGameDriver;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsOnlineSnapshotReader;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsPublicVocationPolicy;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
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
                    // Profile identifiers contain dots; index them literally instead of using config dot notation.
                    $profiles = $configuration->get('game-vocations.profiles', []);
                    $settings = is_array($profiles) ? ($profiles[$profile] ?? []) : [];
                    $catalogPath = is_array($settings) ? ($settings['catalog_path'] ?? '') : '';
                    $aliases = is_array($settings) ? ($settings['public_aliases'] ?? []) : ['invalid' => null];

                    if (! is_array($aliases)) {
                        $aliases = ['invalid_configuration' => null];
                    }

                    $vocations = new TfsVocationCatalog(is_string($catalogPath) ? $catalogPath : '');
                    $schema = new NekiroTfsCharacterSchemaProfile;
                    $publicVocations = new NekiroTfsPublicVocationPolicy($vocations, $aliases);
                    $mapper = new TfsCharacterRowMapper($schema, $publicVocations);
                    $characterReader = new TfsCharacterBulkReader($schema, $publicVocations, $mapper);
                    $onlineReader = new NekiroTfsOnlineSnapshotReader(
                        $schema, $publicVocations, $mapper,
                        $container->make(GameOnlineConfiguration::class)->maximumCharacters(),
                    );

                    return new NekiroTfsGameDriver(
                        $profile,
                        $container,
                        new TfsWriteFailureClassifier,
                        new TfsAccountImportReader,
                        new TfsAccountIdentityPolicy,
                        $schema,
                        $publicVocations,
                        $characterReader,
                        $onlineReader,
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
