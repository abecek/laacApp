<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\Lifecycle\GuildLifecycleGuard;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildWarAgreement;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use JsonException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class PublishGuildWarCommand
{
    public function __construct(
        private DatabaseManager $database,
        private GameBridgeConnection $bridge,
        private GuildConfiguration $configuration,
        private GuildLifecycleGuard $guard,
        private GuildWarJournal $journal,
        private ReconcileGameBridgeOperation $reconcile,
    ) {}

    /**
     * Capability-gated preparation only: no installed Lua handler means no source SQL and no false runtime success.
     *
     * @throws GameBridgeException If the source cannot advertise the exact war protocol.
     * @throws ModelNotFoundException If the scoped agreement disappeared.
     * @throws QueryException If command/audit persistence fails.
     * @throws JsonException If the immutable envelope cannot be encoded.
     * @throws GameDriverOperationException If the active driver cannot initialize.
     * @throws GuildActionRejectedException If another guild operation owns a participant.
     * @throws JsonEncodingException If command/audit model data cannot be encoded.
     * @throws PDOException If local transaction setup/commit fails.
     * @throws Throwable If driver resolution, reconciliation or transaction/model extensions fail.
     */
    public function run(int $agreementId): void
    {
        $selection = GuildWarAgreement::query()->where($this->configuration->scope())->findOrFail($agreementId);
        if ($selection->bridge_operation_id !== null) {
            $this->reconcile->run(GameBridgeOperation::query()->findOrFail($selection->bridge_operation_id));

            return;
        }
        if ($selection->state === 'scheduled' && ! $this->configuration->allowsNewWars()) {
            return;
        }
        $operation = $selection->state === 'scheduled' ? 'guild.war.start.v1' : 'guild.war.end.v1';
        if (! in_array($selection->state, ['scheduled', 'end_pending'], true)
            || ($selection->state === 'scheduled' && $selection->scheduled_at?->isFuture())) {
            return;
        }
        $this->bridge->requireOperation($operation);
        $command = $this->database->connection('app')->transaction(
            fn () => $this->command($selection, $operation), 3,
        );
        if ($command !== null) {
            $this->reconcile->run($command);
        }
    }

    /**
     * Build one envelope under the same ordered guild locks as portal diplomacy.
     *
     * @throws JsonException If immutable payload serialization fails.
     * @throws QueryException If the intent, audit or command cannot be written.
     * @throws ModelNotFoundException If the agreement disappeared after its initial selection.
     * @throws GuildActionRejectedException If a participant is busy or pending dissolution.
     * @throws JsonEncodingException If intent or journal data cannot be encoded.
     * @throws Throwable If local model lifecycle extensions fail.
     */
    private function command(GuildWarAgreement $selection, string $operation): ?GameBridgeOperation
    {
        $guilds = GameGuild::query()->whereIn('id', [$selection->guild_one_id, $selection->guild_two_id])
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($guilds as $guild) {
            $this->guard->idle($guild);
            if ($operation === 'guild.war.start.v1') {
                $this->guard->mutable($guild);
            }
        }
        $war = GuildWarAgreement::query()->lockForUpdate()->findOrFail($selection->id);
        if ($war->bridge_operation_id !== null || $war->state !== $selection->state) {
            return null;
        }
        $payload = json_encode(['agreement_id' => (string) $war->id,
            'identities' => $war->identities, 'terms' => $war->terms, 'mode' => $war->mode,
            'started_at' => $war->started_at?->timestamp,
            'not_before' => $war->scheduled_at?->timestamp,
            'external_war_id' => $war->external_war_id, 'requested_result' => $war->pending_result],
            JSON_THROW_ON_ERROR);
        $command = GameBridgeOperation::query()->create([...$this->configuration->scope(),
            'id' => (string) Str::ulid(), 'user_id' => $war->user_id, 'operation' => $operation,
            'payload' => $payload, 'payload_hash' => hash('sha256', $payload),
            'expires_at' => time() + max(30, min(600, (int) config('game-bridge.command_ttl_seconds', 120)))]);
        $war->update(['bridge_operation_id' => $command->id,
            'pending_action' => $operation === 'guild.war.start.v1' ? 'start' : 'end',
            'state' => $operation === 'guild.war.start.v1' ? 'start_pending' : 'end_pending']);
        $this->journal->record($war, 'dispatched', data: ['command_id' => $command->id]);

        return $command;
    }
}
