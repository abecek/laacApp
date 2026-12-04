<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Moderation;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;

final class FinalizeCharacterTeleport implements GameBridgeResultConsumerInterface
{
    /** Close only source-confirmed outcomes; uncertain runtime effects stay available for review. */
    public function consume(GameBridgeOperation $operation): void
    {
        $validCodes = match ($operation->state) {
            'applied' => ['teleported_online', 'teleported_offline'],
            'rejected' => ['expired', 'invalid_payload', 'character_changed', 'temple_unavailable', 'teleport_failed'],
            default => [],
        };
        if (! in_array($operation->result_code, $validCodes, true)) {
            throw new GameBridgeException('Character teleport requires operator verification.');
        }
        GameBridgeOperation::query()->whereKey($operation->id)->whereNull('finalized_at')
            ->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
    }
}
