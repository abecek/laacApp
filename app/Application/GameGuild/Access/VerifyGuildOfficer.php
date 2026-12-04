<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Access;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameGuild\Contracts\GameGuildAuthorityInterface;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameGuild\GameGuild;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;

final readonly class VerifyGuildOfficer
{
    public function __construct(
        private GuildActorAccess $access,
        private GuildConfiguration $configuration,
        private ResolveActiveGameDriver $drivers,
    ) {}

    /**
     * Portal writes must not trust stale synchronized leadership or vice-leader privileges.
     *
     * @throws AuthorizationException If membership/ownership cannot currently authorize the requested action.
     * @throws QueryException If verified account links or current source authority cannot be read.
     * @throws GameDriverOperationException If the configured source driver cannot be resolved or initialized.
     */
    public function role(User $actor, GameGuild $guild): string
    {
        [$source, $accounts] = $this->source($actor, $guild);

        return $source->guildRole($guild->external_id, $accounts, (int) $guild->data['creationdata']);
    }

    /**
     * Return current source roles separately for every eligible member on verified linked accounts.
     *
     * @return array<array-key, string>
     *
     * @throws AuthorizationException If the actor or source is unavailable.
     * @throws QueryException If verified ownership or current source authority cannot be read.
     * @throws GameDriverOperationException If the configured source driver cannot be resolved or initialized.
     */
    public function characterRoles(User $actor, GameGuild $guild): array
    {
        [$source, $accounts] = $this->source($actor, $guild);

        return $source->guildCharacterRoles($guild->external_id, $accounts, (int) $guild->data['creationdata']);
    }

    /**
     * @return array{GameGuildAuthorityInterface, list<string>}
     *
     * @throws AuthorizationException If actor eligibility, source identity or management permissions changed.
     * @throws QueryException If current verified links cannot be read.
     * @throws GameDriverOperationException If the configured source driver cannot be resolved or initialized.
     */
    private function source(User $actor, GameGuild $guild): array
    {
        $this->access->user($actor);
        $scope = $this->configuration->scope();
        if ($guild->only(array_keys($scope)) !== $scope || $guild->source_missing_at !== null
            || $guild->deleted_at !== null
            || ! $this->configuration->enabled('management_enabled')) {
            throw new AuthorizationException;
        }
        $source = $this->drivers->resolve();
        if (! $source instanceof GameGuildAuthorityInterface) {
            throw new AuthorizationException;
        }
        $accounts = UserGameAccountLink::query()->where($scope)->where('user_id', $actor->id)
            ->where('status', GameAccountLinkStatus::Active)->pluck('external_account_id')->all();

        return [$source, $accounts];
    }
}
