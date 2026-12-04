<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Moderation;

use App\Application\GameBridge\Contracts\GameBridgeExpiryConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\AdminUser;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\CharacterAccessHold;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Consume durable source receipts and optional kick intents. */
final readonly class FinalizeCharacterAccessHold implements GameBridgeExpiryConsumerInterface, GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private RequestGameCharacterKick $kick,
    ) {}

    /** Deliver the unchanged envelope so TFS can return an authoritative expiry or restriction receipt. */
    public function canDeliverExpired(GameBridgeOperation $operation): bool
    {
        return in_array($operation->operation, [
            CharacterAccessHolds::RESTRICT, CharacterAccessHolds::RELEASE, CharacterAccessHolds::RENAME,
        ], true);
    }

    /** Apply only the pending command's receipt. A rejected rename leaves the original restriction active. */
    public function consume(GameBridgeOperation $operation): void
    {
        $kickAfterCommit = $this->database->connection('app')->transaction(function () use (
            $operation,
        ): ?CharacterAccessHold {
            $command = GameBridgeOperation::query()->lockForUpdate()->findOrFail($operation->id);
            if ($command->finalized_at !== null) {
                return null;
            }
            $hold = CharacterAccessHold::query()->where('pending_command_id', $command->id)
                ->lockForUpdate()->firstOrFail();
            $payload = json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR);
            if ($hold->id !== $payload['restriction_id']) {
                throw new GameBridgeException('Restriction identity does not match the source receipt.');
            }
            $kick = $this->applyReceipt($command, $hold, $payload);
            $hold->update(['pending_command_id' => null]);
            $command->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);

            return $kick ? $hold : null;
        });
        if ($kickAfterCommit !== null) {
            $this->kickCharacter($kickAfterCommit);
        }
    }

    /** Close exactly one accepted restriction or retain it on a failed remediation. */
    private function applyReceipt(GameBridgeOperation $command, CharacterAccessHold $hold, array $payload): bool
    {
        if ($command->state === 'rejected') {
            if ($command->operation === CharacterAccessHolds::RESTRICT && $hold->reason === 'name_strike') {
                $hold->update(['active' => null]);
            }

            return false;
        }
        if ($command->result_code === 'restricted' && $command->operation === CharacterAccessHolds::RESTRICT) {
            $hold->update(['source_restricted_at' => now()]);

            return $hold->reason === 'name_strike' && ($payload['kick_on_restriction'] ?? false) === true;
        }
        $this->applyRelease($command, $hold, $payload);
        $hold->update(['active' => null, 'admin_id' => $payload['admin_id'] ?? $hold->admin_id]);

        return false;
    }

    /** Publish a confirmed offline rename or verify that the source released the account restriction. */
    private function applyRelease(GameBridgeOperation $command, CharacterAccessHold $hold, array $payload): void
    {
        if ($command->result_code === 'renamed' && $command->operation === CharacterAccessHolds::RENAME) {
            $hold->character?->update(['name' => $payload['name'],
                'name_normalized' => mb_strtolower(trim($payload['name']))]);
        } elseif ($command->result_code !== 'released' || $command->operation !== CharacterAccessHolds::RELEASE) {
            throw new GameBridgeException('Unsupported character restriction receipt.');
        }
    }

    /** Use the existing audited kick. Its failure leaves the source login restriction active. */
    private function kickCharacter(CharacterAccessHold $hold): void
    {
        try {
            $admin = AdminUser::query()->find($hold->admin_id);
            $user = User::query()->find($hold->user_id);
            if ($admin !== null && $user !== null && $hold->character !== null) {
                $this->kick->requestForNameStrike($admin, $user, $hold->character);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
