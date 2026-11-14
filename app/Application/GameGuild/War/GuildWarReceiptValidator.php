<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuildWar;

final class GuildWarReceiptValidator
{
    /** @throws GameBridgeException If the source did not attest both a valid identity and runtime application. */
    public function envelope(GameBridgeOperation $command): void
    {
        $expected = $command->operation === 'guild.war.start.v1' ? 'war_started' : 'war_ended';
        if ($command->result_code !== $expected || ($command->result_payload['runtime'] ?? null) !== 'applied'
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
        $expected = $command->operation === 'guild.war.start.v1' ? 'active' : 'ended';
        if ([$source->guild_one_id, $source->guild_two_id, $source->state] !==
            [$payload['identities']['one']['id'], $payload['identities']['two']['id'], $expected]) {
            throw new GameBridgeException('Guild war source state requires verification.');
        }
        if ((int) ($source->data['started'] ?? 0) !== $this->startTime($result)) {
            throw new GameBridgeException('Guild war start time requires verification.');
        }
        if ($expected === 'ended') {
            if ((string) $result['war_id'] !== (string) $payload['external_war_id']
                || $result['started_at'] !== $payload['started_at']
                || (int) ($source->data['ended'] ?? 0) !== ($result['ended_at'] ?? null)) {
                throw new GameBridgeException('Guild war end identity/time requires verification.');
            }
            $this->confirmEnd($result, $payload);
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

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $payload
     *
     * @throws GameBridgeException If the final score, requested outcome or actual end timestamp is invalid.
     */
    private function confirmEnd(array $result, array $payload): void
    {
        if (! in_array($result['outcome'] ?? null, ['one', 'two', 'draw', 'unresolved'], true)
            || ! is_int($result['ended_at'] ?? null) || $result['ended_at'] < $result['started_at']) {
            throw new GameBridgeException('Guild war final result is malformed.');
        }
        $this->assertScore($result);
        $this->assertAdministrativeOutcome($result);
        $this->assertAutomaticOutcome($result);
        $requested = $payload['requested_result'];
        if ($requested !== null && (($requested['outcome'] !== 'source'
            && $requested['outcome'] !== $result['outcome'])
            || $requested['reason'] !== ($result['reason'] ?? null))) {
            throw new GameBridgeException('Guild war result differs from the authorized request.');
        }
    }

    /**
     * @param  array<string, mixed>  $result
     *
     * @throws GameBridgeException If final numeric totals are absent, negative or not integer counters.
     */
    private function assertScore(array $result): void
    {
        if (! in_array($result['reason'] ?? null,
            ['peace', 'surrender', 'administrative', 'guild_deleted', 'time_limit', 'frag_limit'], true)) {
            throw new GameBridgeException('Guild war end reason is malformed.');
        }
        foreach (['one_kills', 'two_kills'] as $key) {
            if (! is_int($result[$key] ?? null) || $result[$key] < 0) {
                throw new GameBridgeException('Guild war final score is malformed.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $result
     *
     * @throws GameBridgeException If a source-decided end contradicts the confirmed numeric totals.
     */
    private function assertAutomaticOutcome(array $result): void
    {
        if (in_array($result['reason'], ['time_limit', 'frag_limit'], true)) {
            $expected = $result['one_kills'] === $result['two_kills'] ? 'draw'
                : ($result['one_kills'] > $result['two_kills'] ? 'one' : 'two');
            if ($result['outcome'] !== $expected) {
                throw new GameBridgeException('Guild war outcome contradicts the final frag totals.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $result
     *
     * @throws GameBridgeException If a nonadministrative cause tries to bypass the scoring/peace rules.
     */
    private function assertAdministrativeOutcome(array $result): void
    {
        if ($result['outcome'] === 'unresolved' && $result['reason'] !== 'administrative') {
            throw new GameBridgeException('Only an administrative end may leave a war unresolved.');
        }
    }
}
