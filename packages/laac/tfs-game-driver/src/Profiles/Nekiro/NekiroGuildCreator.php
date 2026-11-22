<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameGuild\Data\GuildCreationData;
use App\Domain\GameGuild\GuildActionRejectedException;
use Illuminate\Database\Connection;
use Illuminate\Database\MultipleRecordsFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\RecordsNotFoundException;
use Laac\TfsGameDriver\Contracts\TfsGuildCreatorInterface;
use PDOException;
use Throwable;

final class NekiroGuildCreator implements TfsGuildCreatorInterface
{
    /**
     * Reuse the write-time predicates without source writes; this observation is not an authorization grant.
     *
     * @throws GuildActionRejectedException If current source requirements are not met.
     * @throws QueryException If the source cannot be read.
     */
    public function assertEligible(Connection $connection, GuildCreationData $request): void
    {
        $account = $connection->table('accounts')->where('id', $request->accountId)->first();
        $player = $connection->table('players')->where('id', $request->characterId)
            ->where('account_id', $request->accountId)->first();
        $this->eligible($connection, $request, $account, $player);
        if (! $request->allowOnlinePreview) {
            $this->assertOffline($connection, $request);
        }
    }

    /**
     * Existing trigger-created ranks are reused, never duplicated; the account lock serializes capacity checks.
     *
     * @throws GuildActionRejectedException If source eligibility or required rank structure is invalid.
     * @throws QueryException If source writes cannot be committed with a confirmed result.
     * @throws RecordsNotFoundException If source triggers remove the required leader rank.
     * @throws MultipleRecordsFoundException If the source contains ambiguous leader ranks.
     * @throws PDOException If the source transaction cannot begin, commit or roll back.
     * @throws Throwable If a source transaction lifecycle listener propagates another failure.
     */
    public function create(Connection $connection, GuildCreationData $request): string
    {
        return $connection->transaction(function () use ($connection, $request): string {
            $account = $connection->table('accounts')->where('id', $request->accountId)->lockForUpdate()->first();
            $player = $connection->table('players')->where('id', $request->characterId)
                ->where('account_id', $request->accountId)->lockForUpdate()->first();
            $this->eligible($connection, $request, $account, $player);
            $this->assertOffline($connection, $request);
            if ($connection->table('guilds')->where('name', $request->name)->exists()) {
                throw new GuildActionRejectedException('This guild name is already in use.');
            }
            $id = $connection->table('guilds')->insertGetId(['name' => $request->name,
                'ownerid' => $request->characterId, 'creationdata' => $request->createdAt, 'motd' => '']);
            foreach ([1 => 'Member', 2 => 'Vice-Leader', 3 => 'Leader'] as $level => $name) {
                if (! $connection->table('guild_ranks')->where('guild_id', $id)->where('level', $level)->exists()) {
                    $connection->table('guild_ranks')->insert(['guild_id' => $id, 'name' => $name, 'level' => $level]);
                }
            }
            $rank = $connection->table('guild_ranks')->where('guild_id', $id)->where('level', 3)->sole();
            $connection->table('guild_membership')->insert(['player_id' => $request->characterId,
                'guild_id' => $id, 'rank_id' => $rank->id, 'nick' => '']);

            return (string) $id;
        });
    }

    /**
     * Reject unknown age/deletion state rather than guessing engine eligibility.
     *
     * @throws GuildActionRejectedException If the current account/character cannot found another guild.
     * @throws QueryException If required source predicates cannot be read.
     */
    private function eligible(
        Connection $connection,
        GuildCreationData $request,
        ?object $account,
        ?object $player,
    ): void {
        if ($account === null || $player === null || (int) $player->level < $request->minimumLevel
            || (int) ($player->deletion ?? 0) !== 0 || (int) ($player->deleted ?? 0) !== 0
            || ! in_array((int) $player->group_id, NekiroTfsCharacterSchemaProfile::DEFAULT_PUBLIC_GROUP_IDS, true)) {
            throw new GuildActionRejectedException('The selected character does not meet guild creation requirements.');
        }
        $this->premiumAndAge($request, $account, $player);
        $this->membershipAndBans($connection, $request);
        $led = $connection->table('guilds')->join('players', 'players.id', '=', 'guilds.ownerid')
            ->where('players.account_id', $request->accountId)->count();
        if ($led >= $request->maximumLed) {
            throw new GuildActionRejectedException('The account has reached its guild leadership limit.');
        }
    }

    /** @throws GuildActionRejectedException If source premium or known character age does not meet policy. */
    private function premiumAndAge(GuildCreationData $request, object $account, object $player): void
    {
        if ($request->premiumRequired && (int) ($account->premium_ends_at ?? 0) <= $request->createdAt) {
            throw new GuildActionRejectedException('Premium is required to create a guild.');
        }
        if ($request->minimumAgeDays > 0 && ((int) ($player->create_date ?? 0) <= 0
            || (int) $player->create_date > $request->createdAt - $request->minimumAgeDays * 86400)) {
            throw new GuildActionRejectedException('The selected character is too new to create a guild.');
        }
    }

    /**
     * @throws GuildActionRejectedException If the player is already a member or the account is banned.
     * @throws QueryException If required source predicates cannot be queried.
     */
    private function membershipAndBans(Connection $connection, GuildCreationData $request): void
    {
        if ($connection->table('guild_membership')->where('player_id', $request->characterId)->exists()) {
            throw new GuildActionRejectedException($request->allowOnlinePreview
                ? 'The selected leader must be without a guild.'
                : 'The selected character must be offline and without a guild.');
        }
        if ($connection->table('account_bans')->where('account_id', $request->accountId)
            ->where(fn ($query) => $query->where('expires_at', 0)
                ->orWhere('expires_at', '>', $request->createdAt))->exists()) {
            throw new GuildActionRejectedException('The game account is banned.');
        }
    }

    /** @throws GuildActionRejectedException If the legacy writer observes a connected founder. */
    private function assertOffline(Connection $connection, GuildCreationData $request): void
    {
        if ($connection->table('players_online')->where('player_id', $request->characterId)->exists()) {
            throw new GuildActionRejectedException('The selected character must be offline and without a guild.');
        }
    }
}
