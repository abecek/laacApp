<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildWarScoring;
use App\Models\GameGuild\GameGuildWar;

final readonly class ReadSourceGuildWarResult
{
    public function __construct(private GuildWarReceiptValidator $receipts) {}

    /**
     * Read source-first results without waiting for command reconciliation; malformed or reused proof stays unknown.
     *
     * @return array{one: int, two: int, outcome: string}|null
     */
    public function read(GameGuildWar $source): ?array
    {
        $proof = json_decode((string) ($source->data['terminal_receipt'] ?? ''), true);
        if ($source->state !== 'ended' || ! is_array($proof) || ! $this->matchesSource($source, $proof)) {
            return null;
        }
        try {
            $this->receipts->terminal($proof);
        } catch (GameBridgeException) {
            return null;
        }

        return ['one' => (int) $proof['one_kills'], 'two' => (int) $proof['two_kills'],
            'outcome' => (string) $proof['outcome']];
    }

    /** @param array<string, mixed> $proof Match the source incarnation and preserve the peace-as-draw rule. */
    private function matchesSource(GameGuildWar $source, array $proof): bool
    {
        return $source->scoring_policy === GuildWarScoring::VERSION
            && ($proof['war_id'] ?? null) === $source->external_id
            && ($proof['started_at'] ?? null) === (int) ($source->data['started'] ?? 0)
            && ($proof['ended_at'] ?? null) === (int) ($source->data['ended'] ?? 0)
            && (($proof['reason'] ?? null) !== 'peace' || ($proof['outcome'] ?? null) === 'draw');
    }
}
