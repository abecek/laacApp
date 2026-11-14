<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\GuildActorAccess;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\InspectGuildLifecycle;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GameGuild;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Source exceptions document propagation, not extra collaborators.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class GuildWarAuthority
{
    public function __construct(
        private GuildActorAccess $access,
        private GuildConfiguration $configuration,
        private InspectGuildLifecycle $source,
    ) {}

    /**
     * Require current verified portal ownership and current source leadership; target selection grants no authority.
     *
     * @throws AuthorizationException If the account or guild leadership cannot authorize diplomacy.
     * @throws ModelNotFoundException If the scoped guild is missing.
     * @throws QueryException If local identity data cannot be read.
     * @throws GameDriverOperationException If the active source driver cannot initialize.
     * @throws GuildActionRejectedException If the active profile does not support source authority reads.
     * @throws InvalidArgumentException If source configuration or limits are invalid.
     * @throws PDOException If source transaction setup/commit fails.
     * @throws RuntimeException If the complete source membership exceeds its configured bound.
     * @throws Throwable If source snapshot/driver extensions fail; callers must not downgrade to local-only authority.
     */
    public function leader(User $user, int $guildId): GameGuild
    {
        $this->access->user($user);
        if (! $this->configuration->enabled('wars_enabled') || ! $this->configuration->enabled('management_enabled')) {
            throw new AuthorizationException;
        }
        $guild = GameGuild::query()->where($this->configuration->scope())->findOrFail($guildId);
        if ($this->access->role($user, $guild) !== 'leader') {
            throw new AuthorizationException;
        }
        $snapshot = $this->source->read($guild);
        if ($snapshot === null || $snapshot->owner !== $guild->leader_id
            || ! ($snapshot->member($snapshot->owner)['eligible'] ?? false)) {
            throw new AuthorizationException;
        }

        return $guild;
    }

    /**
     * Snapshot names and incarnation, not merely a reusable TFS numeric ID.
     *
     * @return array{id: string, created: string, owner: string, name: string}
     */
    public function identity(GameGuild $guild): array
    {
        return ['id' => $guild->external_id, 'created' => (string) $guild->source_created_at,
            'owner' => $guild->leader_id, 'name' => $guild->name];
    }
}
