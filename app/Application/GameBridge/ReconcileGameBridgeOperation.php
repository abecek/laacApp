<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\GameBridge\Contracts\GameBridgeProgressConsumerInterface;
use App\Application\GameBridge\Data\GameBridgeCommandData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use JsonException;
use Throwable;

final readonly class ReconcileGameBridgeOperation
{
    public function __construct(
        private GameBridgeConnection $connection,
        private GameBridgeConsumers $consumers,
    ) {}

    /**
     * Retry identical envelopes, never infer rejection from a timeout or replace a known source success.
     *
     * @throws QueryException If persisting a failure diagnostic also fails.
     * @throws ModelNotFoundException If the durable intent was removed before diagnostic recording.
     * @throws Throwable If a diagnostic model-event listener fails; transport/consumer failures remain retryable.
     */
    public function run(GameBridgeOperation $operation): void
    {
        if ($operation->finalized_at !== null) {
            return;
        }
        try {
            if (! in_array($operation->state, ['applied', 'rejected'], true)) {
                if ($operation->expires_at <= time() && $this->consumers->discardExpired($operation)) {
                    return;
                }
                $this->receive($operation);
            }
            if ($operation->finalized_at !== null) {
                return;
            }
            $this->publishResult($operation);
        } catch (Throwable $exception) {
            report($exception);
            $operation->refresh();
            if ($operation->finalized_at !== null) {
                return;
            }
            $operation->update(['checked_at' => now(),
                'state' => in_array($operation->state, ['applied', 'rejected'], true) ? $operation->state : 'unknown',
                'last_error' => 'Operation requires reconciliation; no new command will be created.']);
        }
    }

    /**
     * Progress consumption is opt-in; existing terminal-only consumers retain their original contract.
     *
     * @throws GameBridgeException If no version-compatible application consumer is installed.
     * @throws BindingResolutionException If the registered consumer cannot be constructed.
     * @throws QueryException If business progress/results cannot be persisted.
     * @throws Throwable If the registered business consumer fails; run() handles and reports this failure.
     */
    private function publishResult(GameBridgeOperation $operation): void
    {
        if (in_array($operation->state, ['applied', 'rejected'], true)) {
            $this->consumers->resolve($operation->operation)->consume($operation);

            return;
        }
        if ($operation->state === 'queued' && ! empty($operation->result_payload)) {
            $consumer = $this->consumers->resolve($operation->operation);
            if ($consumer instanceof GameBridgeProgressConsumerInterface) {
                $consumer->consumeProgress($operation);
            }
        }
    }

    /**
     * @throws GameBridgeException If the envelope/result is unavailable, conflicting or unsupported.
     * @throws GameDriverOperationException If the configured source driver cannot initialize.
     * @throws QueryException If the local acknowledgement cannot be persisted.
     * @throws ModelNotFoundException If the operation disappears before refreshing its state.
     * @throws JsonException If source result data cannot be encoded losslessly for the local acknowledgement.
     * @throws BindingResolutionException If an expired-delivery consumer cannot be constructed.
     * @throws Throwable If a retrieved-model listener or expired-delivery consumer factory fails.
     */
    private function receive(GameBridgeOperation $operation): void
    {
        if (! hash_equals($operation->payload_hash, hash('sha256', $operation->payload))) {
            throw new GameBridgeException('Local command payload integrity check failed.');
        }
        $transport = $this->connection->transport();
        $result = $transport->result($operation->id);
        if ($result === null) {
            if ($operation->expires_at <= time() && ! $this->consumers->canDeliverExpired($operation)) {
                $message = 'An expired command without acknowledgement needs operator verification.';
                throw new GameBridgeException($message);
            }
            $transport->send(new GameBridgeCommandData($operation->id, $operation->server_key,
                $operation->driver_profile, $operation->operation, $operation->payload, $operation->payload_hash,
                $operation->created_at->timestamp, $operation->expires_at));
            $result = $transport->result($operation->id);
        }
        if ($result === null) {
            throw new GameBridgeException('Source command result requires operator verification.');
        }
        $this->assertResult($operation, $result);
        GameBridgeOperation::query()->whereKey($operation->id)->whereNull('finalized_at')
            ->whereNotIn('state', ['applied', 'rejected'])->update(['state' => $result['state'],
                'result_code' => $result['code'],
                'result_payload' => json_encode($result['data'], JSON_THROW_ON_ERROR),
                'checked_at' => now(), 'last_error' => null]);
        $operation->refresh();
    }

    /**
     * @param  array<string, mixed>  $result
     *
     * @throws GameBridgeException If a result belongs to a different immutable envelope or protocol.
     */
    private function assertResult(GameBridgeOperation $operation, array $result): void
    {
        $expected = ['hash' => $operation->payload_hash, 'server' => $operation->server_key,
            'profile' => $operation->driver_profile, 'operation' => $operation->operation,
            'protocol' => 1, 'expiresAt' => $operation->expires_at];
        foreach ($expected as $key => $value) {
            if ($result[$key] !== $value) {
                throw new GameBridgeException('Source command identity requires operator verification.');
            }
        }
        if (! in_array($result['state'], ['queued', 'applied', 'rejected'], true)) {
            throw new GameBridgeException('Source command protocol requires operator verification.');
        }
    }
}
