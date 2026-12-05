<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\GameDriver\Data\CharacterDeletionTarget;
use App\Domain\GameCharacter\CharacterDeletionAction;
use App\Domain\GameCharacter\CharacterDeletionBlockedException;
use App\Domain\GameCharacter\CharacterDeletionRejectedException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Laac\TfsGameDriver\Contracts\TfsCharacterDeletionInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface;
use RuntimeException;

/** The marker belongs to one durable LAAC request; any unrelated engine deletion flag is left untouched. */
readonly class NekiroCharacterDeletion implements TfsCharacterDeletionInterface
{
    protected const MARKER = 'deletion';

    public function __construct(private TfsCharacterSchemaProfileInterface $schema, private Repository $config) {}

    /**
     * Capture source identity only after validating the current offline/dependency boundary.
     *
     * @throws CharacterDeletionRejectedException If ownership or source guards reject scheduling.
     * @throws CharacterDeletionBlockedException If online status or protected dependencies prevent scheduling.
     * @throws QueryException If authoritative inspection fails.
     */
    public function fingerprint(Connection $connection, CharacterDeletionTarget $target): string
    {
        return $connection->transaction(function () use ($connection, $target): string {
            $this->account($connection, $target);
            $player = $connection->table('players')->where('id', $target->characterId)->lockForUpdate()->first();
            $this->identity($player, $target);
            if ((int) $player->{static::MARKER} !== 0) {
                throw new CharacterDeletionRejectedException('This character is already marked for deletion.');
            }
            $this->eligible($connection, $player);

            return $this->hash($player);
        });
    }

    /**
     * Apply only this request's marker to the same source incarnation under account/player locks.
     *
     * @throws CharacterDeletionRejectedException If current source state does not authorize the transition.
     * @throws CharacterDeletionBlockedException If a mark/purge dependency guard rejects the transition.
     * @throws QueryException If a source statement/commit cannot be confirmed.
     * @throws RuntimeException If guarded affected-row confirmation fails.
     */
    public function change(
        Connection $connection,
        CharacterDeletionTarget $target,
        CharacterDeletionAction $action,
    ): void {
        $connection->transaction(function () use ($connection, $target, $action): void {
            $this->account($connection, $target);
            $player = $connection->table('players')->where('id', $target->characterId)->lockForUpdate()->first();
            if ($player === null && $action === CharacterDeletionAction::Purge) {
                return; // A previously committed purge is confirmed absent, never replayed against a replacement.
            }
            $this->identity($player, $target);
            if ($this->hash($player) !== $target->fingerprint) {
                throw new CharacterDeletionRejectedException('The source character identity changed; contact support.');
            }
            $marker = (int) $player->{static::MARKER};
            if ($this->alreadyApplied($action, $marker, $target->marker)) {
                return; // Read under source locks confirms the earlier ambiguous commit's desired result.
            }
            $expected = $action === CharacterDeletionAction::Mark ? 0 : $target->marker;
            if ($marker !== $expected) {
                throw new CharacterDeletionRejectedException('The source deletion marker changed; contact support.');
            }
            if ($action !== CharacterDeletionAction::Cancel) {
                $this->eligible($connection, $player);
            }
            $this->write($connection, $target, $action, $expected);
        });
    }

    /**
     * Source FKs/triggers own item/storage/VIP/membership cleanup. A zero affected-row result is never success.
     *
     * @throws QueryException If the write cannot be confirmed.
     * @throws RuntimeException If source state changed despite the guarded write.
     */
    private function write(Connection $connection, CharacterDeletionTarget $target, CharacterDeletionAction $action,
        int $expected): void
    {
        $query = $connection->table('players')->where('id', $target->characterId)->where(static::MARKER, $expected);
        $count = $action === CharacterDeletionAction::Purge ? $query->delete()
            : $query->update([static::MARKER => $action === CharacterDeletionAction::Mark ? $target->marker : 0]);
        if ($count !== 1) {
            throw new RuntimeException('The guarded source deletion write could not be confirmed.');
        }
    }

    /** An authoritative locked read confirms a prior ambiguous mark/cancellation without another update. */
    private function alreadyApplied(CharacterDeletionAction $action, int $current, int $ours): bool
    {
        return ($action === CharacterDeletionAction::Mark && $current === $ours)
            || ($action === CharacterDeletionAction::Cancel && $current === 0);
    }

    /**
     * Lock the account first, matching character creation's source lock order.
     *
     * @throws CharacterDeletionRejectedException If account identity changed.
     * @throws QueryException If the account cannot be inspected.
     */
    private function account(Connection $connection, CharacterDeletionTarget $target): void
    {
        $account = $connection->table('accounts')->where('id', $target->accountId)->lockForUpdate()->first();
        if ($account === null || strcasecmp(trim($account->name), trim($target->accountName)) !== 0
            || strcasecmp(trim($account->email), trim($target->email)) !== 0) {
            throw new CharacterDeletionRejectedException('The game account identity changed; contact support.');
        }
    }

    /**
     * Never use a guessed public name or a reused engine ID as sufficient ownership evidence.
     *
     * @throws CharacterDeletionRejectedException If the source character is missing or its owner/name changed.
     */
    protected function identity(?object $player, CharacterDeletionTarget $target): void
    {
        if ($player === null || (string) $player->account_id !== $target->accountId
            || $player->name !== $target->characterName) {
            throw new CharacterDeletionRejectedException(
                'This source character is unavailable or belongs to another account.');
        }
    }

    /** Include the optional creation stamp when the deployed schema supplies it. */
    private function hash(object $player): string
    {
        return hash('sha256', serialize([(string) $player->id, (string) $player->account_id,
            $player->name, isset($player->create_date) ? (string) $player->create_date : null]));
    }

    /**
     * Use current locking reads for dependencies whose cascades could release houses or erase guilds/ban evidence.
     *
     * @throws CharacterDeletionBlockedException If the character is protected, online or has unsafe dependencies.
     * @throws QueryException If required source guard tables are unavailable; fail closed.
     */
    private function eligible(Connection $connection, object $player): void
    {
        if ($this->schema->isPrivileged((int) $player->group_id)
            || (string) $player->id === (string) $this->config->get('game-account-bans.moderator_character_id')) {
            throw new CharacterDeletionBlockedException('Protected characters cannot be deleted.');
        }
        foreach ($this->config->get('tfs-character-creation.database_templates', []) as $template) {
            if ((string) ($template['player_id'] ?? '') === (string) $player->id) {
                throw new CharacterDeletionBlockedException('Starter template characters cannot be deleted.');
            }
        }
        if ($connection->table('guilds')->where('ownerid', $player->id)->lockForUpdate()->first(['id']) !== null) {
            throw new CharacterDeletionBlockedException(
                'Transfer leadership or dissolve your guild before deleting this character.');
        }
        $this->checkDependencies($connection, $player);
    }

    protected function checkDependencies(Connection $connection, object $player): void
    {
        foreach (['players_online' => 'player_id', 'houses' => 'owner',
            'account_bans' => 'banned_by', 'account_ban_history' => 'banned_by', 'ip_bans' => 'banned_by',
            'player_namelocks' => 'namelocked_by'] as $table => $column) {
            if ($connection->table($table)->where($column, $player->id)->lockForUpdate()->first([$column]) !== null) {
                throw new CharacterDeletionBlockedException(
                    'This character is online, owns a guild/house or issued a penalty.');
            }
        }
        if ($connection->table('account_bans')->where('account_id', $player->account_id)
            ->where(fn ($query) => $query->where('expires_at', 0)->orWhere('expires_at', '>=', now()->timestamp))
            ->exists()) {
            throw new CharacterDeletionBlockedException('A banned game account cannot delete characters.');
        }
    }
}
