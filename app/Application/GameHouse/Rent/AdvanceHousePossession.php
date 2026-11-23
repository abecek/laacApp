<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\GameAccount\Contracts\GameAccountLookupInterface;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBan\GameAccountBan;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HousePossessionCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Coordinates source eligibility and disposition. */
final readonly class AdvanceHousePossession
{
    public function __construct(
        private HouseConfiguration $houses,
        private HouseRentConfiguration $rent,
        private ResolveHouseRentPayer $payers,
        private ResolveActiveGameDriver $drivers,
        private GameBridgeConnection $bridge,
        private HouseDisposition $disposition,
        private NotifyHousePremiumExpiry $premiumNotices,
        private AdvanceGuildHousePremium $guildPremium,
        private ReconcileGameBridgeOperation $reconcile,
    ) {}

    /**
     * Check house ownership eligibility even when rent collection is switched off.
     *
     * @throws GameDriverOperationException If the configured game driver cannot initialize.
     * @throws InvalidArgumentException If the scope or a protection interval is invalid.
     * @throws JsonException If a premium notice or repossession payload cannot be encoded.
     * @throws QueryException If ownership evidence, cases or commands cannot be read or persisted.
     * @throws ModelNotFoundException If a house or pending command disappears before processing completes.
     * @throws PDOException If the house transaction cannot begin, commit, or roll back.
     * @throws Throwable If a model lifecycle listener or a notification after-commit callback fails.
     */
    public function run(): void
    {
        if ($this->houses->getMode() !== 'read_write') {
            return;
        }
        $canRepossess = $this->isRepossessionAvailable();
        $houses = GameHouse::query()->where($this->houses->getScope())->whereNull('source_missing_at')
            ->whereNotNull('owner_id')->where('market_held', false);
        $this->restrictCandidates($houses);
        foreach ($houses->lazyById(200) as $house) {
            $reasons = $this->getReasons($house);
            $command = $house->getConnection()->transaction(
                fn (): ?GameBridgeOperation => $this->advance($house, $reasons, $canRepossess),
                3,
            );
            if ($command !== null) {
                $this->reconcile->run($command);
            }
        }
    }

    /** A missing native handler pauses repossessions while premium cases and notices can still be recorded. */
    private function isRepossessionAvailable(): bool
    {
        try {
            $this->bridge->requireOperation(QueueHouseDisposition::OPERATION);

            return true;
        } catch (GameBridgeException) {
            return false;
        }
    }

    /**
     * When premium checks are disabled, visit only owners with active cases, defaults or permanent bans.
     *
     * @param  Builder<GameHouse>  $houses
     */
    private function restrictCandidates(Builder $houses): void
    {
        if ($this->rent->isOwnershipPremiumRequired()) {
            return;
        }
        $scope = $this->houses->getScope();
        $bans = GameAccountBan::query()
            ->where($scope)
            ->where('expires_at', 0)
            ->select('external_account_id');
        $owners = GameCharacter::query()
            ->where($scope)
            ->whereNull('source_missing_at')
            ->whereIn('external_account_id', $bans)->select('external_character_id');
        $houses->where(fn (Builder $candidates) => $candidates->whereIn('owner_id', $owners)
            ->orWhereHas('activeRentBill', fn (Builder $bills) => $bills->where('state', 'awaiting_repossession'))
            ->orWhereHas('possessionCases', fn (Builder $cases) => $cases
                ->whereIn('state', ['protected', 'pending', 'review', 'informational'])));
    }

    /**
     * A missing key means eligibility cannot safely be evaluated.
     *
     * @return array{account?: string, ban?: int|null, premium?: int|null}
     */
    private function getReasons(GameHouse $house): array
    {
        $payer = $this->payers->getPayer($house);
        if ($payer === null) {
            return [];
        }
        $accountId = $payer['character']->external_account_id;
        $reasons = ['account' => $accountId];
        if ($payer['guild'] === '0') {
            $ban = GameAccountBan::query()->where($this->houses->getScope())->where('external_account_id', $accountId)
                ->where('expires_at', 0)->first();
            $reasons['ban'] = $ban?->banned_at;
        }
        if (! $this->rent->isOwnershipPremiumRequired()) {
            return $reasons + ['premium' => null];
        }
        $driver = $this->drivers->resolve();
        if ($driver instanceof GameAccountLookupInterface) {
            $expiry = $driver->findGameAccountByExternalId($accountId)?->premiumEndsAt;
            if ($expiry !== null) {
                $reasons['premium'] = $expiry <= time() ? $expiry : null;
            }
        }

        return $reasons;
    }

    /**
     * Recheck ownership under the lock before acting on observed eligibility.
     *
     * @param  array{account?: string, ban?: int|null, premium?: int|null}  $reasons
     *
     * @throws InvalidArgumentException If the scope or a protection interval is invalid.
     * @throws JsonException If a premium notice or repossession payload cannot be encoded.
     * @throws QueryException If ownership evidence, cases or commands cannot be read or persisted.
     * @throws ModelNotFoundException If the observed house no longer exists.
     * @throws Throwable If a model lifecycle listener or a notification dispatch hook fails.
     */
    private function advance(GameHouse $observed, array $reasons, bool $canRepossess): ?GameBridgeOperation
    {
        $house = GameHouse::query()->where($this->houses->getScope())->lockForUpdate()->findOrFail($observed->id);
        $payer = $this->payers->getPayer($house);
        if ($payer === null || $house->market_held || $house->source_missing_at !== null
            || ($reasons['account'] ?? null) !== $payer['character']->external_account_id) {
            return null;
        }
        $key = $this->payers->getOwnershipKey($house);
        if ($key !== $this->payers->getOwnershipKey($observed)) {
            return null;
        }
        if ($payer['guild'] !== '0') {
            if (array_key_exists('premium', $reasons)) {
                $this->guildPremium->run($house, $payer['character'], $reasons['premium']);
            }

            return null;
        }
        if (! $this->prepareCases($house, $key)) {
            return null;
        }
        unset($reasons['account']);
        $reasons['rent'] = $this->getRentDefault($house, $key);

        return $this->advanceCases($house, $key, $reasons, $payer, $canRepossess);
    }

    /**
     * Check confirmed reasons and queue only the first eligible disposition.
     *
     * @param  array<string, int|null>  $reasons
     * @param  array{character: GameCharacter, guild: string, user: int|null}  $payer
     *
     * @throws InvalidArgumentException If a protection interval is invalid.
     * @throws JsonException If a premium notice or repossession payload cannot be encoded.
     * @throws QueryException If cases or commands cannot be read or persisted.
     * @throws Throwable If a model lifecycle listener or a notification dispatch hook fails.
     */
    private function advanceCases(
        GameHouse $house,
        string $key,
        array $reasons,
        array $payer,
        bool $canRepossess,
    ): ?GameBridgeOperation {
        $active = HousePossessionCase::query()->where('house_id', $house->id);
        foreach ($reasons as $reason => $event) {
            if ($event === null) {
                $this->resolveCase(clone $active, $reason);

                continue;
            }
            $case = $this->getOrRestartCase($house, $key, $reason, $event);
            if ($reason === 'premium' && $case->state === 'protected') {
                $this->premiumNotices->queue($house, $case, $payer['character'], $payer['user']);
            }
            if ($canRepossess && $case->state === 'protected' && $case->protected_until <= time()) {
                return $this->disposition->queue($house, $case, $payer['character'], $payer['user']);
            }
        }

        return null;
    }

    /**
     * Close this protection without revoking administrator decisions on other cases.
     *
     * @param  Builder<HousePossessionCase>  $active
     *
     * @throws QueryException If the case cannot be closed.
     */
    private function resolveCase(Builder $active, string $reason): void
    {
        $updates = ['state' => 'resolved'];
        if ($reason === 'premium' && ! $this->rent->isOwnershipPremiumRequired()) {
            $updates['result_code'] = HousePossessionCase::PREMIUM_DISABLED;
        }
        $active->where('reason', $reason)->where('state', 'protected')->update($updates);
    }

    /**
     * Resume a previously disabled premium requirement with a full grace period.
     *
     * @throws InvalidArgumentException If the protection interval is invalid.
     * @throws QueryException If the case cannot be read or updated.
     * @throws Throwable If a model lifecycle listener fails.
     */
    private function getOrRestartCase(GameHouse $house, string $key, string $reason, int $event): HousePossessionCase
    {
        $until = $reason === 'rent' ? time()
            : time() + $this->rent->getSeconds($reason.'_grace');
        $case = HousePossessionCase::query()->firstOrCreate([
            'house_id' => $house->id, 'ownership_key' => $key, 'reason' => $reason, 'event_at' => $event,
        ], ['protected_until' => $until, 'state' => 'protected']);
        // Legacy records closed while the requirement was off have no result code.
        if ($reason === 'premium' && $case->state === 'resolved'
            && in_array($case->result_code, [null, HousePossessionCase::PREMIUM_DISABLED], true)) {
            $case->update([
                'state' => 'protected',
                'protected_until' => $until,
                'next_premium_notice_at' => null,
                'result_code' => null,
            ]);
        }

        return $case;
    }

    /** Close outdated protection records and serialize new dispositions. */
    private function prepareCases(GameHouse $house, string $key): bool
    {
        if (($house->source_type ?? $house->local_type) !== 'house') {
            return false;
        }
        $cases = HousePossessionCase::query()->where('house_id', $house->id);
        (clone $cases)->where('ownership_key', '<>', $key)->where('state', 'protected')
            ->update(['state' => 'resolved']);

        return ! $cases->where('state', 'pending')->exists();
    }

    /** Expose rent default only after the active bill exhausted its protection. */
    private function getRentDefault(GameHouse $house, string $key): ?int
    {
        $bill = $house->activeRentBill()->first();

        return $this->rent->isEnabled() && $bill?->state === 'awaiting_repossession'
            && $bill->ownership_key === $key ? $bill->due_at : null;
    }
}
