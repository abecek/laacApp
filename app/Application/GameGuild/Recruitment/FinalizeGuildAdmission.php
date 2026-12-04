<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Data\GuildRecruitmentClosureData;
use App\Application\GameGuild\GuildCharacterReservations;
use App\Application\GameGuild\Membership\RecordGuildMembershipTenure;
use App\Application\GameGuild\Synchronization\SynchronizeGuilds;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncStatus;
use App\Domain\GameGuild\GuildRecruitmentClosureReason;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class FinalizeGuildAdmission implements GameBridgeResultConsumerInterface
{
    public function __construct(
        private SynchronizeGuilds $sync,
        private DatabaseManager $database,
        private GuildCharacterReservations $reservations,
        private GuildRecruitmentLocks $locks,
        private SupersedeGuildRecruitment $obsolete,
        private RecordGuildMembershipTenure $tenure,
    ) {}

    /**
     * Do not mark a confirmed source join locally complete until its scoped projection is available.
     *
     * @throws GameBridgeException If acknowledged membership cannot yet be observed or result code is unsupported.
     * @throws JsonException If the stored command payload is corrupt.
     * @throws JsonEncodingException If the operation audit payload cannot be serialized by its Eloquent cast.
     * @throws ModelNotFoundException If the reserved request or operation is missing.
     * @throws QueryException If result/projection metadata cannot be read or persisted.
     * @throws PDOException If the local finalization transaction cannot begin, commit or roll back.
     * @throws Throwable If a transaction listener or synchronization cache/log extension fails.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        if (! hash_equals($operation->payload_hash, hash('sha256', $operation->payload))) {
            throw new GameBridgeException('Local command payload integrity check failed.');
        }
        $payload = json_decode($operation->payload, true, 32, JSON_THROW_ON_ERROR);
        $scope = $operation->only(['server_key', 'driver_key', 'driver_profile']);
        if ($operation->state === 'applied') {
            $this->confirmProjection($operation, $payload, $scope);
        }
        $this->database->connection('app')->transaction(function () use ($operation, $scope): void {
            $current = GameBridgeOperation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();
            if ($current->finalized_at !== null) {
                return;
            }
            $selected = GuildRecruitmentRequest::query()->where('bridge_operation_id', $current->id)->firstOrFail();
            $this->locks->character($scope, $selected->character_id, $selected->guild_id);
            $request = GuildRecruitmentRequest::query()->whereKey($selected->id)
                ->lockForUpdate()->firstOrFail();
            if (! in_array($current->state, ['applied', 'rejected'], true) || $request->state !== 'processing') {
                throw new GameBridgeException('Local admission state requires operator verification.');
            }
            $this->applyOutcome($current, $request);
            if ($current->state === 'applied') {
                $this->tenure->record($current, $request);
            }
            $this->retireSiblings($current, $request, $scope);
            $this->reservations->release($current->id);
            GuildOperation::query()->create([...$scope, 'guild_id' => $request->guild_id,
                'operation_key' => (string) Str::ulid(), 'user_id' => $current->user_id,
                'action' => $current->state === 'applied' ? 'guild_join_confirmed' : 'guild_join_rejected',
                'state' => 'confirmed',
                'payload' => ['bridge_id' => $current->id, 'request_id' => $request->id,
                    'result_code' => $current->result_code, 'after' => ['state' => $request->state]]]);
            $current->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $scope
     *
     * @throws GameBridgeException If source success is not yet present in a compatible local publication.
     * @throws QueryException If the local membership lookup or failed-sync journal cannot be read/written.
     * @throws Throwable If a synchronization cache/log extension propagates a failure outside its catch boundary.
     */
    private function confirmProjection(GameBridgeOperation $operation, array $payload, array $scope): void
    {
        if ($operation->result_code !== 'joined') {
            throw new GameBridgeException('Unsupported guild admission result requires verification.');
        }
        $result = $this->sync->synchronize(GameSyncDataset::Guilds);
        $membership = GameGuildMembership::query()->where($scope)->whereNull('source_missing_at')
            ->where('guild_id', $payload['guild_id'])->where('character_id', $payload['character_id']);
        if ($result->status !== GameSyncStatus::Completed || ! $membership->exists()) {
            throw new GameBridgeException('The game confirmed admission; local synchronization is pending.');
        }
    }

    /**
     * @throws QueryException If recording a confirmed outcome fails inside the caller's transaction.
     * @throws Throwable If a recruitment-request saving/updated model listener fails.
     */
    private function applyOutcome(GameBridgeOperation $operation, GuildRecruitmentRequest $request): void
    {
        $success = $operation->state === 'applied';
        $expired = $request->expires_at !== null && $request->expires_at->isPast();
        $terminal = $success || $expired;
        $request->update(['state' => $success ? 'accepted' : ($expired ? 'expired' : 'pending'),
            'active_key' => $terminal ? null : $request->active_key,
            'bridge_operation_id' => $success ? $operation->id : null,
            'admission_result_code' => $success ? null : $operation->result_code,
            'decided_at' => $terminal ? now() : null]);
    }

    /**
     * Preserve the exact rejected command as historical evidence when its result definitively retires the grant.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws ModelNotFoundException If the confirmed destination guild is unavailable locally.
     * @throws QueryException If retirement or source-evidence linkage cannot be persisted.
     * @throws JsonEncodingException If a retirement audit cannot be serialized.
     * @throws Throwable If request/audit model listeners fail inside the finalization transaction.
     */
    private function retireSiblings(
        GameBridgeOperation $operation,
        GuildRecruitmentRequest $request,
        array $scope,
    ): void {
        $reason = $this->closureReason($operation);
        if ($reason === null) {
            return;
        }
        $joined = $reason === GuildRecruitmentClosureReason::JoinedGuild
            ? GameGuild::query()->findOrFail($request->guild_id) : null;
        if ($operation->state === 'rejected') {
            $request->update(['bridge_operation_id' => $operation->id]);
        }
        $this->obsolete->afterOutcome($scope, $request->character_id,
            new GuildRecruitmentClosureData($reason, $joined?->id, $joined?->name), $operation->id,
            $reason === GuildRecruitmentClosureReason::GuildUnavailable ? $request->guild_id : null);
        $request->refresh();
    }

    /** Only definitive source outcomes justify retirement; timeouts, online rejection and unknown failures do not. */
    private function closureReason(GameBridgeOperation $operation): ?GuildRecruitmentClosureReason
    {
        if ($operation->state === 'applied') {
            return GuildRecruitmentClosureReason::JoinedGuild;
        }

        return match ($operation->result_code) {
            'already_member' => GuildRecruitmentClosureReason::AlreadyMember,
            'ownership_changed' => GuildRecruitmentClosureReason::OwnershipChanged,
            'guild_changed' => GuildRecruitmentClosureReason::GuildUnavailable,
            default => null,
        };
    }
}
