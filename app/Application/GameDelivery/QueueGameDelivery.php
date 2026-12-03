<?php

declare(strict_types=1);

namespace App\Application\GameDelivery;

use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Support\Str;
use JsonException;

/** Immutable source-scoped request shared by future consumers of native game delivery.
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class QueueGameDelivery
{
    /**
     * @param  array<string, string>  $scope
     * @param  array<string, string>  $fields
     *
     * @throws JsonException
     */
    public function queue(array $scope, int $userId, string $operation, array $fields): string
    {
        $payload = json_encode($fields, JSON_THROW_ON_ERROR);
        $id = (string) Str::ulid();
        GameBridgeOperation::query()->create([
            ...$scope,
            'id' => $id,
            'user_id' => $userId,
            'operation' => $operation,
            'payload' => $payload,
            'payload_hash' => hash('sha256', $payload),
            'expires_at' => time() + 86_400,
        ]);

        return $id;
    }
}
