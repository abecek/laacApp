<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameBan\Contracts\GameBanSourceInterface;
use App\Domain\GameBan\GameBanAction;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanHistoryRecord;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBan\GameBanSourceFailureException;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameBan\GameAccountBanHistory;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\User;
use Illuminate\Database\QueryException;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class ImportGameBanHistory
{
    public function __construct(private GameBanConfiguration $configuration, private GameBanTargets $targets) {}

    /**
     * Validate the entire read before publication; history is append-only, never a mail or status event.
     *
     * @param  list<GameBanHistoryRecord>  $rows
     *
     * @throws GameBanConflictException If the source truncates history or supplies malformed timestamps/reasons.
     */
    public function validate(array $rows): void
    {
        if (count($rows) > $this->configuration->historyMaximumRows()) {
            throw new GameBanConflictException('Account ban history exceeds its configured row limit.');
        }
        foreach ($rows as $row) {
            if ($row->ban->bannedAt < 0 || $row->endedAt < $row->ban->bannedAt
                || $row->endedAt > now()->timestamp || ! $this->validFields($row)) {
                throw new GameBanConflictException('Invalid account ban history row.');
            }
        }
    }

    /**
     * Associate only a currently verified active link; preserve unlinked observations without guessing ownership.
     *
     * @param  list<GameBanHistoryRecord>  $rows
     *
     * @throws GameBanSourceFailureException If an identity cannot be checked.
     * @throws QueryException If an observation cannot be stored.
     */
    public function import(array $rows, GameBanSourceInterface $source): void
    {
        $scope = $this->configuration->scope();
        $owners = [];
        foreach ($rows as $row) {
            $accountId = $row->ban->accountId;
            if (! array_key_exists($accountId, $owners)) {
                $owners[$accountId] = $this->owner($accountId, $source);
            }
            $key = hash('sha256', serialize([$scope, $row->fingerprint()]));
            $entry = GameAccountBanHistory::query()->firstOrCreate(['entry_key' => $key], $scope + [
                'external_account_id' => $row->ban->accountId, 'source_id' => $row->sourceId,
                'moderator_external_id' => $row->ban->moderatorId, 'moderator_name' => $row->ban->moderatorName,
                'reason' => $row->ban->reason, 'banned_at' => $row->ban->bannedAt,
                'ended_at' => $row->endedAt, 'observed_at' => now('UTC'),
            ]);
            $this->associate($entry, $row, $owners[$accountId]);
        }
    }

    /**
     * Never transfer a previously assigned historical entry to a later owner of a reused engine account ID.
     *
     * @throws QueryException If a verified association cannot be persisted.
     */
    private function associate(
        GameAccountBanHistory $entry,
        GameBanHistoryRecord $row,
        ?User $user,
    ): void {
        $scope = $this->configuration->scope();
        if ($user === null
            || ($entry->getAttribute('user_id') !== null && $entry->getAttribute('user_id') !== $user->id)) {
            return;
        }
        $matches = GameAccountBanOperation::query()->where($scope)->where('user_id', $user->id)
            ->where('external_account_id', $row->ban->accountId)->where('action', GameBanAction::Impose)
            ->where('state', 'completed')->get()->filter(function (GameAccountBanOperation $operation) use ($row) {
                if ($operation->after_expires_at === null) {
                    return false;
                }
                $original = new GameBanRecord($row->ban->accountId, $row->ban->reason, $row->ban->bannedAt,
                    $operation->after_expires_at, $row->ban->moderatorId);

                return $original->fingerprint() === $operation->after_fingerprint;
            });
        $entry->update([
            'user_id' => $user->id, 'operation_id' => $matches->count() === 1 ? $matches->first()->id : null,
        ]);
    }

    /**
     * Verify each source account once per import, not once per historical ban.
     *
     * @throws GameBanSourceFailureException If authoritative identity cannot be read.
     * @throws QueryException If the compatible local link cannot be read.
     */
    private function owner(string $accountId, GameBanSourceInterface $source): ?User
    {
        $link = UserGameAccountLink::query()->where($this->configuration->scope())
            ->where('status', GameAccountLinkStatus::Active)->where('external_account_id', $accountId)->first();
        if ($link === null) {
            return null;
        }
        $identity = $source->readBanIdentity($accountId);
        $user = User::query()->find($link->user_id);

        return $user !== null && $identity !== null
            && $this->targets->stillMatches($user, $link->id, $accountId, $identity->fingerprint()) ? $user : null;
    }

    /** Refuse oversized or empty identifiers before inserting any source observations. */
    private function validFields(GameBanHistoryRecord $row): bool
    {
        return mb_strlen($row->ban->reason) <= 255 && trim($row->ban->accountId) !== ''
            && strlen($row->ban->accountId) <= 128 && strlen($row->sourceId) <= 128
            && strlen($row->ban->moderatorId) <= 128;
    }
}
