<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Domain\GameBan\GameBanRecord;
use App\Models\GameBan\GameAccountBan;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;

final readonly class GameBanProjection
{
    public function __construct(private DatabaseManager $database, private GameBanConfiguration $configuration) {}

    /**
     * Replace the complete source scope inside the caller's checkpoint transaction.
     *
     * @param  list<GameBanRecord>  $bans
     *
     * @throws QueryException If the app projection cannot be written.
     */
    public function replace(array $bans, int $observedAt): void
    {
        $table = $this->database->connection('app')->table('game_account_bans');
        $table->where('server_key', $this->configuration->scope()['server_key'])->delete();

        foreach (array_chunk($bans, 200) as $chunk) {
            $table->insert(array_map(fn (GameBanRecord $ban): array => $this->row($ban, $observedAt), $chunk));
        }
    }

    /**
     * Publish a confirmed runtime operation without claiming a successful full snapshot.
     *
     * @throws QueryException If the app projection cannot be written.
     */
    public function apply(string $accountId, ?GameBanRecord $ban): void
    {
        if ($ban === null || ! $ban->isActiveAt(now()->timestamp)) {
            GameAccountBan::query()->where($this->configuration->scope())
                ->where('external_account_id', $accountId)->delete();

            return;
        }

        GameAccountBan::query()->upsert(
            [$this->row($ban, now()->timestamp)],
            ['server_key', 'external_account_id'],
        );
    }

    /** @return array<string, int|string|null> */
    private function row(GameBanRecord $ban, int $observedAt): array
    {
        return $this->configuration->scope() + [
            'external_account_id' => $ban->accountId,
            'reason' => $ban->reason,
            'banned_at' => $ban->bannedAt,
            'expires_at' => $ban->expiresAt,
            'moderator_name' => $ban->moderatorName,
            'source_fingerprint' => $ban->fingerprint(),
            'observed_at' => gmdate('Y-m-d H:i:s', $observedAt),
        ];
    }
}
