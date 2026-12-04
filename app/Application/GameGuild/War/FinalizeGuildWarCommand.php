<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\GameBridge\Contracts\GameBridgeExpiryConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Synchronization\SynchronizeGuilds;
use App\Application\GameGuild\War\Contracts\GuildWarStakeHandlerInterface;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncStatus;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GuildWarAgreement;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use RuntimeException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class FinalizeGuildWarCommand implements
    GameBridgeExpiryConsumerInterface,
    GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private SynchronizeGuilds $sync,
        private GuildWarJournal $journal,
        private GuildWarStakeHandlerInterface $stakes,
        private GuildWarReceiptValidator $receipts,
    ) {}

    /** War SQL recovers an existing execution before expiry checks; new expired mutations are rejected atomically. */
    public function canDeliverExpired(GameBridgeOperation $operation): bool
    {
        return in_array($operation->operation, ['guild.war.start.v1', 'guild.war.end.v1'], true);
    }

    /**
     * A terminal runtime receipt AND a matching complete source projection are required before local success.
     *
     * @throws GameBridgeException If receipt integrity, runtime effect or projected source evidence is unconfirmed.
     * @throws ModelNotFoundException If a durable agreement/command disappeared.
     * @throws QueryException If result/audit persistence fails.
     * @throws JsonException If immutable payload bytes cannot be decoded.
     * @throws GuildActionRejectedException If a nonempty stake reaches the no-stake handler.
     * @throws JsonEncodingException If result/journal persistence cannot encode its payload.
     * @throws PDOException If local transaction setup/commit fails.
     * @throws GameDriverOperationException If source synchronization cannot initialize the driver.
     * @throws InvalidArgumentException If source sync configuration is invalid.
     * @throws RuntimeException If the source snapshot exceeds its configured bounds.
     * @throws Throwable If synchronization or transaction/model extensions fail.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        if (! hash_equals($operation->payload_hash, hash('sha256', $operation->payload))) {
            throw new GameBridgeException('Guild war command integrity check failed.');
        }
        $payload = json_decode($operation->payload, true, 32, JSON_THROW_ON_ERROR);
        if ($operation->state === 'applied') {
            $this->confirm($operation, $payload);
        }
        $this->database->connection('app')->transaction(function () use ($operation): void {
            $command = GameBridgeOperation::query()->lockForUpdate()->findOrFail($operation->id);
            if ($command->finalized_at !== null) {
                return;
            }
            $war = GuildWarAgreement::query()->where('bridge_operation_id', $command->id)->lockForUpdate()
                ->firstOrFail();
            if (! in_array($command->state, ['applied', 'rejected'], true)) {
                throw new GameBridgeException('Guild war result requires verification.');
            }
            if ($command->state === 'rejected') {
                $this->reject($war);
            } elseif ($command->state === 'applied') {
                $this->apply($war, $command);
            }
            $war->fill(['bridge_operation_id' => null, 'pending_action' => null])->save();
            $this->journal->record($war, $command->state, data: [
                'command_id' => $command->id, 'code' => $command->result_code, 'result' => $command->result_payload,
            ]);
            $command->update(['finalized_at' => now()]);
        }, 3);
    }

    /** @throws GuildActionRejectedException If the default stake guard detects an unsupported real reservation. */
    private function reject(GuildWarAgreement $war): void
    {
        $starting = $war->pending_action === 'start';
        $war->fill(['state' => $starting ? 'invalidated' : 'active',
            'active_pair' => $starting ? null : $war->active_pair, 'pending_result' => null,
            'removal_requested_at' => null]);
        if ($starting) {
            $this->stakes->release($this->journal->stakeContext($war, 'release'));
        }
    }

    /**
     * Reject a receipt that has not completed the runtime refresh or does not describe the requested war.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws GameBridgeException If complete source evidence is absent or inconsistent.
     * @throws QueryException If the local source-war projection cannot be read.
     * @throws GameDriverOperationException If source synchronization cannot initialize the driver.
     * @throws GuildActionRejectedException If source synchronization is unsupported by the active profile.
     * @throws InvalidArgumentException If source sync configuration is invalid.
     * @throws JsonEncodingException If source snapshot publication cannot encode its payload.
     * @throws PDOException If source/local snapshot transaction setup or commit fails.
     * @throws RuntimeException If the source snapshot exceeds its configured bounds.
     * @throws Throwable If snapshot publication or persistence extensions fail.
     */
    private function confirm(GameBridgeOperation $command, array $payload): void
    {
        $result = $command->result_payload;
        $this->receipts->envelope($command);
        if ($this->sync->synchronize(GameSyncDataset::GuildWars)->status !== GameSyncStatus::Completed) {
            throw new GameBridgeException('Guild war projection is pending.');
        }
        $source = GameGuildWar::query()->where($command->only(['server_key', 'driver_key', 'driver_profile']))
            ->where('external_id', $result['war_id'])->whereNull('source_missing_at')->first();
        if ($source === null) {
            throw new GameBridgeException('Guild war source state requires verification.');
        }
        $this->receipts->projection($source, $command, $payload);
    }

    /**
     * @throws GuildActionRejectedException If a real stake or invalid settlement reaches the default no-stake handler.
     */
    private function apply(GuildWarAgreement $war, GameBridgeOperation $command): void
    {
        $data = $command->result_payload;
        if ($war->pending_action === 'start' && $command->result_code !== 'war_already_ended') {
            $war->fill(['state' => 'active', 'external_war_id' => (string) $data['war_id'],
                'started_at' => gmdate('Y-m-d H:i:s', $data['started_at'])]);

            return;
        }
        $this->settle($war, $data['outcome']);
        $war->fill(['state' => 'ended', 'active_pair' => null, 'outcome' => $data['outcome'],
            'external_war_id' => (string) $data['war_id'], 'started_at' => gmdate('Y-m-d H:i:s', $data['started_at']),
            'end_reason' => $data['reason'], 'ended_at' => gmdate('Y-m-d H:i:s', $data['ended_at']),
            'final_score' => ['one' => $data['one_kills'], 'two' => $data['two_kills']],
            'peace_by' => null, 'peace_expires_at' => null, 'pending_result' => null,
            'deleted_at' => $war->removal_requested_at !== null ? now() : null]);
    }

    /** @throws GuildActionRejectedException If a real stake requires an unavailable escrow provider. */
    private function settle(GuildWarAgreement $war, string $outcome): void
    {
        if ($outcome === 'unresolved') {
            $this->stakes->release($this->journal->stakeContext($war, 'release'));

            return;
        }
        $this->stakes->settle($this->journal->stakeContext($war, 'settle'), $outcome);
    }
}
