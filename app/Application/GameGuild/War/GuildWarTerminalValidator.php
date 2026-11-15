<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildWarScoring;

/** Validate terminal scoring and authorized causes independently from transport/source identity checks. */
final readonly class GuildWarTerminalValidator
{
    public function __construct(private GuildWarScoring $scoring = new GuildWarScoring) {}

    /**
     * Validate final counters, outcome and the authorized end cause after receipt start-time validation.
     *
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $payload
     *
     * @throws GameBridgeException If the final score, requested outcome or actual end timestamp is invalid.
     */
    public function validate(array $result, array $payload): void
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
            $expected = $this->scoring->outcome($result['one_kills'], $result['two_kills']);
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
