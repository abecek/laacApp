<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuildWar;

final class GuildWarReceiptValidator
{
    public function __construct(private GuildWarTerminalValidator $results = new GuildWarTerminalValidator) {}

    /**
     * Apply the same final-score rules to source-first public results and command receipts.
     *
     * @param  array<string, mixed>  $result
     *
     * @throws GameBridgeException If the terminal result violates timestamp, counter or outcome rules.
     */
    public function terminal(array $result): void
    {
        $this->startTime($result);
        $this->results->validate($result, ['requested_result' => null]);
    }

    /** @throws GameBridgeException If the source did not attest both a valid identity and runtime application. */
    public function envelope(GameBridgeOperation $command): void
    {
        $expected = $command->operation === 'guild.war.start.v1' ? 'war_started' : 'war_ended';
        if (! in_array($command->result_code, [$expected, 'war_already_ended'], true)
            || ($command->result_payload['runtime'] ?? null) !== 'applied'
            || ! preg_match('/^[1-9][0-9]*$/D', (string) ($command->result_payload['war_id'] ?? ''))) {
            throw new GameBridgeException('Guild war runtime confirmation is incomplete.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws GameBridgeException If source participants, lifecycle state or timestamps disagree with the receipt.
     */
    public function projection(GameGuildWar $source, GameBridgeOperation $command, array $payload): void
    {
        $result = $command->result_payload;
        $priorEnd = $command->result_code === 'war_already_ended';
        $expected = $this->isStartReceipt($command) ? 'active' : 'ended';
        $advancedStart = $expected === 'active' && $source->state === 'ended';
        if ([$source->guild_one_id, $source->guild_two_id, $source->state] !==
            [$payload['identities']['one']['id'], $payload['identities']['two']['id'],
                $advancedStart ? 'ended' : $expected]) {
            throw new GameBridgeException('Guild war source state requires verification.');
        }
        if ((int) ($source->data['started'] ?? 0) !== $this->startTime($result)) {
            throw new GameBridgeException('Guild war start time requires verification.');
        }
        if ($advancedStart) {
            $this->confirmAdvancedStart($source, $result);
        }
        if ($expected === 'ended') {
            $this->confirmEndIdentity($source, $command, $payload);
            $this->results->validate($result, $priorEnd ? ['requested_result' => null] : $payload);
            $this->confirmProof($source, $command, $priorEnd);
        }
    }

    /**
     * A delayed start acknowledgement remains true after termination. Finalize the historical start only;
     * the normal end command must separately verify the terminal result and its completed runtime refresh.
     *
     * @param  array<string, mixed>  $result
     *
     * @throws GameBridgeException If source history is absent, malformed or belongs to another war incarnation.
     */
    private function confirmAdvancedStart(GameGuildWar $source, array $result): void
    {
        $proof = json_decode((string) ($source->data['terminal_receipt'] ?? ''), true);
        if (! is_array($proof) || $source->external_id !== $result['war_id']
            || ! is_string($proof['terminal_id'] ?? null) || $proof['terminal_id'] === ''
            || (($proof['reason'] ?? null) === 'peace' && ($proof['outcome'] ?? null) !== 'draw')) {
            throw new GameBridgeException('Advanced war state requires independent terminal proof.');
        }
        foreach (['war_id' => $source->external_id, 'started_at' => $result['started_at'],
            'ended_at' => (int) ($source->data['ended'] ?? 0)] as $field => $value) {
            if (($proof[$field] ?? null) !== $value) {
                throw new GameBridgeException('Advanced war proof belongs to a different incarnation.');
            }
        }
        $this->terminal($proof);
    }

    /** Only a start acknowledgement without a terminal receipt expects a historically active source. */
    private function isStartReceipt(GameBridgeOperation $command): bool
    {
        return $command->operation === 'guild.war.start.v1' && $command->result_code !== 'war_already_ended';
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws GameBridgeException If a terminal response changes the requested war identity or source end time.
     */
    private function confirmEndIdentity(GameGuildWar $source, GameBridgeOperation $command, array $payload): void
    {
        $result = $command->result_payload;
        if (($command->operation !== 'guild.war.start.v1'
            && ((string) $result['war_id'] !== (string) $payload['external_war_id']
                || $result['started_at'] !== $payload['started_at']))
            || (int) ($source->data['ended'] ?? 0) !== ($result['ended_at'] ?? null)) {
            throw new GameBridgeException('Guild war end identity/time requires verification.');
        }
    }

    /**
     * Source-synced proof, not a flag in the acknowledgement alone, authorizes a different earlier outcome.
     *
     * @throws GameBridgeException If a prior-terminal receipt has no independent matching source proof.
     */
    private function confirmProof(GameGuildWar $source, GameBridgeOperation $command, bool $priorEnd): void
    {
        $raw = $source->data['terminal_receipt'] ?? null;
        if ($raw === null && ! $priorEnd) {
            return; // Historical non-runtime profiles have no ledger; their original strict contract remains.
        }
        $proof = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($proof) || ! is_string($proof['terminal_id'] ?? null)) {
            throw new GameBridgeException('Source terminal proof requires verification.');
        }
        foreach (['war_id', 'started_at', 'ended_at', 'reason', 'outcome', 'one_kills', 'two_kills',
            'terminal_id'] as $field) {
            if (($command->result_payload[$field] ?? null) !== ($proof[$field] ?? null)) {
                throw new GameBridgeException('Source terminal proof differs from the acknowledgement.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $result
     *
     * @throws GameBridgeException If the source start timestamp is missing, nonpositive or not a JSON integer.
     */
    private function startTime(array $result): int
    {
        $timestamp = $result['started_at'] ?? null;
        if (! is_int($timestamp) || $timestamp < 1) {
            throw new GameBridgeException('Guild war start time requires verification.');
        }

        return $timestamp;
    }
}
