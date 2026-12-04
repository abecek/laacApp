<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Lifecycle;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameGuild\Contracts\GameGuildLifecycleReaderInterface;
use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GameGuild;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;

final readonly class InspectGuildLifecycle
{
    public function __construct(private ResolveActiveGameDriver $drivers, private GuildConfiguration $configuration) {}

    /**
     * Never infer disappearance or eligibility from an unavailable or truncated source.
     *
     * @throws GuildActionRejectedException If this profile/source identity is unsupported or unavailable.
     * @throws GameDriverOperationException If the driver cannot initialize.
     * @throws QueryException If the source cannot be read.
     * @throws InvalidArgumentException If source limits/configuration are invalid.
     * @throws RuntimeException If the complete membership exceeds its bound.
     * @throws Throwable If snapshot transaction listeners fail.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     */
    public function read(GameGuild $guild): ?GuildLifecycleSnapshotData
    {
        if ($guild->only(array_keys($this->configuration->scope())) !== $this->configuration->scope()) {
            throw new GuildActionRejectedException('The guild is unavailable.');
        }
        $driver = $this->drivers->resolve();
        if (! $driver instanceof GameGuildLifecycleReaderInterface) {
            throw new GuildActionRejectedException('Guild lifecycle operations are unavailable for this profile.');
        }

        return $driver->readGuildLifecycle($guild->external_id, $guild->source_created_at,
            $this->configuration->number('maximum_rows'));
    }
}
