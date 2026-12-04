<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Activity;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildActivity;
use App\Models\GameGuild\GuildLifecycleOperation;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use JsonException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class PublishGuildActivity
{
    public function __construct(
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
        private DatabaseManager $database,
        private GuildConfiguration $configuration,
    ) {}

    /**
     * Retain one immutable command across retries; unavailable delivery never replays a business mutation.
     *
     * @throws GameBridgeException|GameDriverOperationException If no compatible notification handler is available.
     * @throws QueryException|JsonException If the outbox command cannot be persisted or encoded.
     * @throws ModelNotFoundException If an existing immutable bridge command has disappeared.
     * @throws JsonEncodingException If an outbox model extension provides malformed JSON data.
     * @throws PDOException If the local transaction cannot begin, commit or roll back.
     * @throws Throwable If transaction/model listeners or diagnostic reporting fail.
     */
    public function publish(int $id): void
    {
        $operation = $this->database->connection('app')->transaction(function () use ($id) {
            $guildId = GuildActivity::query()->whereKey($id)->value('guild_id');
            if ($guildId !== null) {
                GameGuild::query()->whereKey($guildId)->lockForUpdate()->first();
            }
            $notice = GuildActivity::query()->lockForUpdate()->find($id);
            if ($notice === null || $notice->finished_at !== null) {
                return null;
            }
            $guild = GameGuild::query()->where($this->configuration->scope())->find($notice->guild_id);
            if ($notice->bridge_operation_id !== null) {
                return GameBridgeOperation::query()->findOrFail($notice->bridge_operation_id);
            }
            if ($this->isObsolete($notice, $guild)) {
                $notice->update(['finished_at' => now(), 'result_code' => 'obsolete']);

                return null;
            }
            assert($guild instanceof GameGuild);
            $this->bridge->requireOperation('guild.activity.v1');
            $payload = json_encode($notice->payload, JSON_THROW_ON_ERROR);
            $command = GameBridgeOperation::query()->create([
                ...$guild->only(['server_key', 'driver_key', 'driver_profile']),
                'id' => (string) Str::ulid(), 'operation' => 'guild.activity.v1', 'payload' => $payload,
                'payload_hash' => hash('sha256', $payload), 'expires_at' => time() + 300,
            ]);
            $notice->update(['bridge_operation_id' => $command->id]);

            return $command;
        }, 3);
        if ($operation !== null) {
            $this->reconcile->run($operation);
        }
    }

    /**
     * Suppress stale presentations and never address a recycled source guild identity.
     *
     * @throws QueryException If the current lifecycle state cannot be checked.
     */
    private function isObsolete(GuildActivity $notice, ?GameGuild $guild): bool
    {
        $obsolete = $guild === null || $guild->source_missing_at !== null || $guild->deleted_at !== null
            || $guild->source_created_at !== (int) $notice->payload['guild_created']
            || (int) $notice->payload['occurred_at'] <= time() - 3600
            || ($notice->payload['event'] === 'name_change_required'
                && $notice->event_key !== $guild->id.':name-change-required:'.$guild->name_hold_operation_id);

        return $obsolete || $this->isSupersededSuccession($notice);
    }

    /**
     * A fast source completion must not be followed by a delayed "waiting for confirmation" announcement.
     *
     * @throws QueryException If the original lifecycle intent cannot be read.
     */
    private function isSupersededSuccession(GuildActivity $notice): bool
    {
        $states = match ($notice->payload['event']) {
            'succession_pending' => ['waiting', 'processing'], 'succession_attention' => ['attention'],
            default => null,
        };
        if ($states === null) {
            return false;
        }

        return ! GuildLifecycleOperation::query()->whereKey($notice->lifecycle_operation_id)
            ->where('guild_id', $notice->guild_id)
            ->whereIn('state', $states)->exists();
    }
}
