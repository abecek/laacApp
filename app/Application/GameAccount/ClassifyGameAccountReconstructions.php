<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Data\GameAccountClassificationResult;
use App\Domain\Account\PublicNicknameFormatPolicy;
use App\Domain\GameAccount\GameAccountReconstructionConflict;
use App\Domain\GameAccount\GameAccountReconstructionPolicy;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Turn freshly observed engine accounts into an actionable reconstruction status.
 *
 * Classification is a separate step from enumeration because decision rules need to see the whole
 * server: whether an address is shared can only be answered once every account has been recorded.
 * Records are processed in bounded chunks, and the facts each rule needs are resolved with one set
 * query per chunk rather than per row, so a server with a very large account table neither exhausts
 * the command's memory nor issues a query per account.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class ClassifyGameAccountReconstructions
{
    private const int CHUNK_SIZE = 500;

    public function __construct(
        private GameAccountReconstructionPolicy $policy,
        private PublicNicknameFormatPolicy $nicknameFormat,
    ) {}

    /**
     * Classify every unclassified record for the server and report bounded counters.
     *
     * A record whose address already belongs to a LAAC identity is removed rather than parked when this
     * sweep is the first to observe it: it must never become an actionable row, and keeping it would
     * duplicate a live identity's address into a second table. A record an operator has already seen is
     * demoted to a conflict instead, because silently deleting reviewed state would be worse.
     */
    public function classify(string $serverKey): GameAccountClassificationResult
    {
        $ready = $conflicts = $noContact = $excluded = $deleted = 0;

        GameAccountReconstruction::query()
            ->where('server_key', $serverKey)
            ->where('status', GameAccountReconstructionStatus::Imported->value)
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function (Collection $records) use (
                $serverKey,
                &$ready,
                &$conflicts,
                &$noContact,
                &$excluded,
                &$deleted,
            ): void {
                $facts = $this->resolveChunkFacts($serverKey, $records);

                foreach ($records as $record) {
                    $emailKey = $record->email_normalized;
                    $nameKey = $record->account_name_normalized;
                    $decision = $this->policy->classify(
                        alreadyLinked: isset($facts['linked'][$record->external_account_id]),
                        privileged: $record->privileged,
                        hasUsableEmail: $emailKey !== null,
                        duplicateEmailGroup: $emailKey !== null
                            && ($facts['emailGroups'][$emailKey] ?? 0) > 1,
                        emailTaken: $emailKey !== null && isset($facts['userEmails'][$emailKey]),
                        nicknameValid: $this->nicknameFormat->isValid($record->account_name),
                        nicknameTaken: isset($facts['userNicknames'][$nameKey]),
                    );

                    if ($decision->conflict === GameAccountReconstructionConflict::EmailTaken) {
                        $record->delete();
                        $deleted++;

                        continue;
                    }

                    $record->forceFill([
                        'status' => $decision->status,
                        'conflict_reason' => $decision->conflict,
                    ])->save();

                    match ($decision->status) {
                        GameAccountReconstructionStatus::Ready => $ready++,
                        GameAccountReconstructionStatus::Conflict => $conflicts++,
                        GameAccountReconstructionStatus::NoContact => $noContact++,
                        GameAccountReconstructionStatus::Excluded => $excluded++,
                        default => null,
                    };
                }
            });

        return new GameAccountClassificationResult($ready, $conflicts, $noContact, $excluded, $deleted);
    }

    /**
     * Resolve every fact the policy needs for one chunk with four bounded set queries.
     *
     * @param  Collection<int, GameAccountReconstruction>  $records
     * @return array{
     *     emailGroups: array<string, int>,
     *     userEmails: array<string, true>,
     *     userNicknames: array<string, true>,
     *     linked: array<string, true>
     * }
     */
    private function resolveChunkFacts(string $serverKey, Collection $records): array
    {
        $emails = array_values(array_unique(array_filter(
            $records->pluck('email_normalized')->all(),
            static fn (mixed $email): bool => is_string($email) && $email !== '',
        )));
        $names = array_values(array_unique($records->pluck('account_name_normalized')->all()));
        $externalIds = array_values(array_unique($records->pluck('external_account_id')->all()));

        return [
            'emailGroups' => $this->emailGroupCounts($serverKey, $emails),
            'userEmails' => $this->matchingUserValues('email', $emails),
            'userNicknames' => $this->matchingUserValues('nickname', $names),
            'linked' => array_fill_keys(
                UserGameAccountLink::query()
                    ->where('server_key', $serverKey)
                    ->whereIn('external_account_id', $externalIds)
                    ->pluck('external_account_id')
                    ->all(),
                true,
            ),
        ];
    }

    /**
     * Count how many engine accounts on this server share each address.
     *
     * `email_normalized` is written by this application and is always lowercased, so an exact indexed
     * comparison is correct here. Revoked records are excluded because an operator has already decided
     * they are out of scope and they must not keep a surviving sibling parked as a duplicate.
     *
     * @param  list<string>  $emails
     * @return array<string, int>
     */
    private function emailGroupCounts(string $serverKey, array $emails): array
    {
        if ($emails === []) {
            return [];
        }

        $observed = GameAccountReconstruction::query()
            ->where('server_key', $serverKey)
            ->whereIn('email_normalized', $emails)
            ->where('status', '!=', GameAccountReconstructionStatus::Revoked->value)
            ->pluck('email_normalized')
            ->all();

        return array_count_values(array_filter($observed, 'is_string'));
    }

    /**
     * Find which lowercased values already belong to a LAAC identity.
     *
     * The comparison has to lower the stored column rather than match it directly. LAAC never normalized
     * the case of `users.email`, and its uniqueness currently depends on the production collation, so an
     * exact comparison would silently disagree between MariaDB and the SQLite used by the test suite.
     * The expression is fixed and every candidate is a bound parameter.
     *
     * @param  list<string>  $values
     * @return array<string, true>
     */
    private function matchingUserValues(string $column, array $values): array
    {
        if ($values === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($values), '?'));
        $matches = User::query()
            ->whereRaw("LOWER({$column}) IN ({$placeholders})", $values)
            ->pluck($column)
            ->all();
        $keys = [];

        foreach ($matches as $match) {
            if (is_string($match)) {
                $keys[mb_strtolower(trim($match))] = true;
            }
        }

        return $keys;
    }
}
