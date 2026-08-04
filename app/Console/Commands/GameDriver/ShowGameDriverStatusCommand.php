<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\ResolveActiveGameDriver;
use Illuminate\Console\Command;

final class ShowGameDriverStatusCommand extends Command
{
    protected $signature = 'game:driver:status';

    protected $description = 'Show the active game driver and its engine-neutral capabilities.';

    public function handle(
        GameDriverConfiguration $configuration,
        ResolveActiveGameDriver $resolver,
        GameDriverRegistry $registry,
    ): int {
        try {
            $descriptor = $resolver->resolve()->descriptor();
        } catch (GameDriverOperationException $exception) {
            $this->components->error($exception->getMessage());
            $this->line('Failure category: '.$exception->failureCategory->value);

            return self::FAILURE;
        }

        $capabilities = array_map(
            static fn ($capability): string => $capability->value,
            $descriptor->capabilities,
        );
        $this->table(['Property', 'Value'], [
            ['Configured key', $configuration->activeDriverKey()],
            ['Resolved key', $descriptor->key],
            ['Name', $descriptor->name],
            ['Package', $descriptor->packageName],
            ['Driver version', $descriptor->version],
            ['Driver API', (string) $descriptor->apiVersion],
            ['Profile', $descriptor->profile],
            ['Server key', $configuration->serverKey()],
            ['Capabilities', $capabilities === [] ? 'none' : implode(', ', $capabilities)],
            ['Registered drivers', implode(', ', $registry->registeredKeys()) ?: 'none'],
        ]);

        return self::SUCCESS;
    }
}
