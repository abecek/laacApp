<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\Contracts\GameAccountMigrationLookupInterface;
use App\Domain\GameAccount\GameAccountLinkSelector;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountOperationType;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Domain\GameAccount\GameAccountRecordData;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PDOException;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class LinkExistingGameAccount
{
    public function __construct(
        private ResolveActiveGameDriver $drivers,
        private GameDriverConfiguration $configuration,
        private DatabaseManager $database,
    ) {}

    /**
     * Link only existing, independently selected records. Write only to the application database.
     *
     * @return array{userId: int, accountId: string}
     *
     * @throws InvalidArgumentException If the selection is invalid, ambiguous, or conflicts with current state.
     * @throws GameAccountOperationException|GameDriverOperationException If the game source cannot be read.
     * @throws PDOException|QueryException If the local inspection or publication fails.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function link(
        GameAccountLinkSelector $selector,
        string $identity,
        ?string $tfsAccountId,
        bool $dryRun,
    ): array {
        $identity = strtolower(trim($identity));
        $sourceValue = $this->sourceValue($selector, $identity, $tfsAccountId);
        $driver = $this->drivers->resolve();
        if (! $driver instanceof GameAccountMigrationLookupInterface) {
            throw new InvalidArgumentException('The configured driver does not support migration lookups.');
        }

        $descriptor = $driver->descriptor();
        if ($descriptor->profile !== $this->configuration->profile()) {
            throw new InvalidArgumentException('Configure an explicit game driver profile before linking accounts.');
        }

        $matches = $driver->findGameAccountsForMigration($selector, $sourceValue);
        if (count($matches) !== 1) {
            throw new InvalidArgumentException('The selection must identify exactly one game account.');
        }
        $account = $matches[0];
        $matchedValue = match ($selector) {
            GameAccountLinkSelector::Id => $account->externalAccountId,
            GameAccountLinkSelector::Nickname => strtolower(trim($account->nickname)),
            GameAccountLinkSelector::Email => strtolower(trim($account->email)),
        };
        if ($matchedValue !== $sourceValue) {
            throw new InvalidArgumentException('The source returned a non-exact match for the supplied identity.');
        }
        $server = $this->configuration->serverKey();

        return $this->database->connection('app')->transaction(function () use (
            $selector, $identity, $account, $server, $descriptor, $dryRun,
        ): array {
            $user = $this->user($selector, $identity, $dryRun);
            $this->validatePair($user, $account, $server, $dryRun);

            if (! $dryRun) {
                $link = $user->gameAccountLinks()->create([
                    'server_key' => $server,
                    'driver_key' => $descriptor->key,
                    'driver_profile' => $descriptor->profile,
                    'external_account_id' => $account->externalAccountId,
                    'status' => GameAccountLinkStatus::Active,
                    'credentials_managed' => false,
                    'premium_ends_at' => $account->premiumEndsAt,
                    'last_reconciled_at' => now(),
                ]);
                $this->audit($link);
            }

            return ['userId' => $user->id, 'accountId' => $account->externalAccountId];
        });
    }

    /**
     * Validate the mode's arity and values before any game connection is opened.
     *
     * @throws InvalidArgumentException For an invalid identity or argument combination.
     */
    private function sourceValue(GameAccountLinkSelector $selector, string $identity, ?string $tfsAccountId): string
    {
        if ($selector === GameAccountLinkSelector::Id) {
            if ($tfsAccountId === null || ! $this->validIds($identity, $tfsAccountId)) {
                throw new InvalidArgumentException('ID mode requires a positive LAAC user ID and TFS account ID.');
            }

            return $tfsAccountId;
        }

        if ($tfsAccountId !== null || $identity === '' || strlen($identity) > 255
            || ($selector === GameAccountLinkSelector::Email && ! filter_var($identity, FILTER_VALIDATE_EMAIL))) {
            throw new InvalidArgumentException('This mode requires exactly one valid nickname or email.');
        }

        return $identity;
    }

    /** LAAC keys must fit a positive integer, and TFS keys must be canonical decimal strings. */
    private function validIds(string $identity, string $tfsAccountId): bool
    {
        return filter_var($identity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false
            && preg_match('/^[1-9][0-9]{0,18}$/D', $tfsAccountId) === 1;
    }

    /**
     * Lock the selected user on publication so its identity cannot change between validation and attachment.
     *
     * @throws InvalidArgumentException If the LAAC selection is missing or ambiguous.
     * @throws QueryException If the local identity cannot be read.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    private function user(GameAccountLinkSelector $selector, string $identity, bool $dryRun): User
    {
        $query = User::query();
        match ($selector) {
            GameAccountLinkSelector::Id => $query->whereKey((int) $identity),
            GameAccountLinkSelector::Nickname => $query->whereRaw('LOWER(TRIM(nickname)) = ?', [$identity]),
            GameAccountLinkSelector::Email => $query->whereRaw('LOWER(TRIM(email)) = ?', [$identity]),
        };
        $users = ($dryRun ? $query : $query->lockForUpdate())->limit(2)->get();
        if ($users->count() !== 1) {
            throw new InvalidArgumentException('The selection must identify exactly one LAAC user.');
        }

        return $users->firstOrFail();
    }

    /**
     * Refuse mismatched identities, replacement of links, and in-flight reconstruction.
     *
     * @throws InvalidArgumentException If this pair cannot safely be linked.
     * @throws QueryException If existing local links or recovery state cannot be read.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    private function validatePair(User $user, GameAccountRecordData $account, string $server, bool $dryRun): void
    {
        if ($user->status !== PublicUserStatus::Active || $user->email_verified_at === null) {
            throw new InvalidArgumentException('The LAAC user must be active and have a verified email.');
        }
        $nickname = strtolower(trim($user->nickname));
        $email = strtolower(trim($user->email));
        if ($nickname === '' || $account->externalAccountId === ''
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || $nickname !== strtolower(trim($account->nickname)) || $email !== strtolower(trim($account->email))) {
            throw new InvalidArgumentException('The LAAC and TFS nickname and email must both match.');
        }

        $this->ensureNoOutstandingRecovery($account, $server, $dryRun);
        if (UserGameAccountLink::query()->where('server_key', $server)->where(function ($query) use ($user, $account) {
            $query->where('user_id', $user->id)->orWhere('external_account_id', $account->externalAccountId);
        })->exists()) {
            throw new InvalidArgumentException('The LAAC user or game account already has a link on this server.');
        }
    }

    /**
     * Do not attach an account while an existing recovery or cross-database write may still complete.
     *
     * @throws InvalidArgumentException If recovery or a game operation is still outstanding.
     * @throws QueryException If the local recovery state cannot be read.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    private function ensureNoOutstandingRecovery(GameAccountRecordData $account, string $server, bool $dryRun): void
    {
        $reconstruction = GameAccountReconstruction::query()->where('server_key', $server)
            ->where('external_account_id', $account->externalAccountId);
        $record = ($dryRun ? $reconstruction : $reconstruction->lockForUpdate())->first();
        if (in_array($record?->status, [
            GameAccountReconstructionStatus::LinkSent, GameAccountReconstructionStatus::Completing,
        ], true)) {
            throw new InvalidArgumentException('Resolve the outstanding reconstruction before linking this account.');
        }
        if (GameAccountOperation::query()->where('server_key', $server)
            ->where('external_account_id', $account->externalAccountId)
            ->whereIn('status', [GameAccountOperationStatus::Prepared, GameAccountOperationStatus::GameCommitted])
            ->exists()) {
            throw new InvalidArgumentException('Resolve the unfinished game account operation before linking.');
        }
    }

    /**
     * Journal the successful attachment in the same transaction, without storing contact or credential data.
     *
     * @throws QueryException If the audit row cannot be written.
     */
    private function audit(UserGameAccountLink $link): void
    {
        $uuid = (string) Str::uuid();
        $now = now();
        GameAccountOperation::query()->create([
            'operation_uuid' => $uuid,
            'idempotency_key' => hash('sha256', $uuid),
            'user_id' => $link->user_id,
            'game_account_link_id' => $link->id,
            'server_key' => $link->server_key,
            'driver_key' => $link->driver_key,
            'driver_profile' => $link->driver_profile,
            'operation_type' => GameAccountOperationType::LinkExisting,
            'status' => GameAccountOperationStatus::Completed,
            'external_account_id' => $link->external_account_id,
            'started_at' => $now,
            'completed_at' => $now,
        ]);
    }
}
