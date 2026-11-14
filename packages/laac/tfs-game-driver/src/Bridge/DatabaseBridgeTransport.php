<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Bridge;

use App\Application\GameBridge\Contracts\GameBridgeMetricsInterface;
use App\Application\GameBridge\Contracts\GameBridgeTransportInterface;
use App\Application\GameBridge\Data\GameBridgeCommandData;
use App\Domain\GameBridge\GameBridgeException;
use Illuminate\Database\Connection;
use Throwable;

/** Generic SQL queue transport; no guild predicates or source-schema writes belong here. */
final readonly class DatabaseBridgeTransport implements GameBridgeMetricsInterface, GameBridgeTransportInterface
{
    public function __construct(private Connection $connection) {}

    /** @throws GameBridgeException If delivery fails or a duplicate command ID has different immutable bytes. */
    public function send(GameBridgeCommandData $command): void
    {
        try {
            // The duplicate branch deliberately changes nothing; INSERT IGNORE would hide unrelated SQL errors.
            $this->connection->statement('INSERT INTO laac_bridge_commands '
                .'(id,protocol_version,server_key,profile,operation,payload,payload_hash,created_at,expires_at) '
                .'VALUES (?,1,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id', [
                    $command->id, $command->server, $command->profile, $command->operation, $command->payload,
                    $command->hash, $command->createdAt, $command->expiresAt,
                ]);
            $row = $this->connection->table('laac_bridge_commands')->where('id', $command->id)->first();
            $this->assertEnvelope($row, $command);
        } catch (GameBridgeException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new GameBridgeException('Game bridge delivery requires verification.', previous: $exception);
        }
    }

    /**
     * @return array{state: string, code: string|null, hash: string, server: string, profile: string,
     *     operation: string, protocol: int, expiresAt: int, data: array<array-key, mixed>}|null
     *
     * @throws GameBridgeException If a source acknowledgement cannot be read.
     */
    public function result(string $id): ?array
    {
        try {
            $row = $this->connection->table('laac_bridge_commands')->where('id', $id)->first();
            if ($row === null) {
                return null;
            }
            $data = $row->result_json === null ? []
                : json_decode((string) $row->result_json, true, 32, JSON_THROW_ON_ERROR);
            if (! is_array($data)) {
                throw new GameBridgeException('Game bridge result data is invalid.');
            }

            return ['state' => (string) $row->state,
                'code' => $row->result_code === null ? null : (string) $row->result_code,
                'hash' => (string) $row->payload_hash, 'server' => (string) $row->server_key,
                'profile' => (string) $row->profile, 'operation' => (string) $row->operation,
                'protocol' => (int) $row->protocol_version, 'expiresAt' => (int) $row->expires_at, 'data' => $data];
        } catch (Throwable $exception) {
            throw new GameBridgeException('Game bridge acknowledgement is unavailable.', previous: $exception);
        }
    }

    /**
     * @return array{profile: string, protocol: int, capabilities: list<string>, checkedAt: int}|null
     *
     * @throws GameBridgeException If source status cannot be read or is malformed.
     */
    public function status(string $server): ?array
    {
        try {
            $row = $this->connection->table('laac_bridge_status')->where('server_key', $server)->first();
            if ($row === null) {
                return null;
            }
            $capabilities = json_decode((string) $row->capabilities, true, 32, JSON_THROW_ON_ERROR);
            if (! is_array($capabilities) || ! array_is_list($capabilities)
                || count(array_filter($capabilities, 'is_string')) !== count($capabilities)) {
                throw new GameBridgeException('Game bridge capabilities are invalid.');
            }

            return ['profile' => (string) $row->profile, 'protocol' => (int) $row->protocol_version,
                'capabilities' => $capabilities, 'checkedAt' => (int) $row->checked_at];
        } catch (Throwable $exception) {
            throw new GameBridgeException('Game bridge diagnostics are unavailable.', previous: $exception);
        }
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws GameBridgeException If optional source telemetry is missing or corrupt.
     */
    public function metrics(string $server, string $profile): ?array
    {
        try {
            $row = $this->connection->table('laac_bridge_metrics')
                ->where('server_key', $server)->where('profile', $profile)->first();
            if ($row === null) {
                return null;
            }
            $data = json_decode((string) $row->metrics, true, 16, JSON_THROW_ON_ERROR);
            if (! is_array($data)) {
                throw new GameBridgeException('Malformed bridge metrics.');
            }

            return [...$data, 'checked_at' => (int) $row->checked_at];
        } catch (Throwable $exception) {
            throw new GameBridgeException('Bridge metrics unavailable.', previous: $exception);
        }
    }

    /** @throws GameBridgeException If a duplicate ID refers to a different immutable command. */
    private function assertEnvelope(?object $row, GameBridgeCommandData $command): void
    {
        if ($row === null) {
            throw new GameBridgeException('Game bridge delivery requires verification.');
        }
        $expected = ['payload' => $command->payload, 'payload_hash' => $command->hash,
            'server_key' => $command->server, 'profile' => $command->profile, 'operation' => $command->operation,
            'protocol_version' => 1, 'expires_at' => $command->expiresAt, 'created_at' => $command->createdAt];
        $actual = [...(array) $row, 'protocol_version' => (int) $row->protocol_version,
            'expires_at' => (int) $row->expires_at, 'created_at' => (int) $row->created_at];
        foreach ($expected as $key => $value) {
            if ($actual[$key] !== $value) {
                throw new GameBridgeException('A conflicting game bridge command requires operator verification.');
            }
        }
    }
}
