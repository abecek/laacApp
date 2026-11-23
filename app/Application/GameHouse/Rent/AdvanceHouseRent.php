<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameHouse\HouseRentPolicy;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseRentBill;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Rent orchestration and the durable bridge boundary.
 * @SuppressWarnings("PHPMD.StaticAccess") Laravel rate limiter and ULID facilities.
 */
final readonly class AdvanceHouseRent
{
    public const string OPERATION = 'house.rent.debit.v1';

    public const string PAYMENT_COOLDOWN_MESSAGE = 'Please wait before trying another rent payment.';

    public function __construct(
        private HouseConfiguration $houses,
        private HouseRentConfiguration $configuration,
        private ResolveHouseRentPayer $payers,
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
        private DatabaseManager $database,
        private NotifyGuildHouseRentReview $guildReview,
        private PrepareHouseRentBill $bills,
        private HouseRentPolicy $policy,
    ) {}

    /**
     * Observe the bridge before processing eligible properties in small batches.
     *
     * @throws GameBridgeException If the required bridge capability is unavailable.
     * @throws GameDriverOperationException If the configured game driver cannot initialize.
     * @throws InvalidArgumentException If the rent or source configuration is invalid.
     * @throws QueryException|JsonEncodingException If the rent update or review notice cannot be persisted.
     * @throws JsonException If the payment command cannot be encoded.
     * @throws ModelNotFoundException If the bridge command disappears before diagnostics can be recorded.
     * @throws PDOException If the rent transaction cannot begin, commit, or roll back.
     * @throws Throwable If a model lifecycle listener or a notification after-commit callback fails.
     */
    public function run(): void
    {
        if (! $this->configuration->isEnabled()) {
            return;
        }
        $this->requireBridge();
        $scope = $this->houses->getScope();
        $terms = $this->configuration->getTerms();
        $houses = GameHouse::query()
            ->where($scope)
            ->whereNull('source_missing_at')
            ->whereNotNull('owner_id')
            ->where('market_held', false)
            ->where(fn ($query) => $query
                ->whereRaw('COALESCE(rent_override, rent) > 0')
                ->orWhereHas('activeRentBill'))
            ->orderByRaw('CASE WHEN next_rent_at IS NULL THEN 0 ELSE next_rent_at END')
            ->orderBy('id')
            ->cursor();
        foreach ($houses as $house) {
            if ($house->next_rent_at === null || $house->next_rent_at <= time()
                || $house->rent_ownership_key !== $this->payers->getOwnershipKey($house)) {
                $this->process($house->id, $terms);
            }
        }
    }

    /**
     * Ask for payment using the same serialized bill path as the scheduler.
     *
     * @throws GameBridgeException If the required bridge capability is unavailable.
     * @throws GameDriverOperationException If the configured game driver cannot initialize.
     * @throws InvalidArgumentException If the rent or source configuration is invalid.
     * @throws QueryException|JsonEncodingException If the rent update or review notice cannot be persisted.
     * @throws JsonException If the payment command cannot be encoded.
     * @throws ModelNotFoundException If the bridge command disappears before diagnostics can be recorded.
     * @throws PDOException If the rent transaction cannot begin, commit, or roll back.
     * @throws Throwable If a model lifecycle listener or a notification after-commit callback fails.
     */
    public function pay(int $houseId, User $user): bool
    {
        if (! $this->configuration->isEnabled() || ! $user->hasVerifiedEmail()) {
            throw new GameBridgeException('Rent payments are unavailable.');
        }
        $this->requireBridge();

        if ($this->isManualPaymentThrottled($houseId, $user)) {
            throw new GameBridgeException(self::PAYMENT_COOLDOWN_MESSAGE);
        }
        $queued = $this->process($houseId, $this->configuration->getTerms(), $user->id);
        if ($queued) {
            RateLimiter::hit($this->getManualPaymentThrottleKey($houseId, $user), 60);
        }

        return $queued;
    }

    public function isManualPaymentThrottled(int $houseId, User $user): bool
    {
        return RateLimiter::tooManyAttempts($this->getManualPaymentThrottleKey($houseId, $user), 1);
    }

    private function getManualPaymentThrottleKey(int $houseId, User $user): string
    {
        return 'house-rent:manual:'.$user->id.':'.$houseId;
    }

    /**
     * @throws GameBridgeException If the debit capability is unavailable.
     * @throws GameDriverOperationException If the configured game driver cannot initialize.
     */
    private function requireBridge(): void
    {
        $this->bridge->requireOperation(self::OPERATION,
            'House rent requires a compatible bridge and native TFS rent disabled.');
    }

    /**
     * Persist the payment command or review transition under the house lock.
     *
     * @param  array<string, int>  $terms
     *
     * @throws InvalidArgumentException If the source configuration is invalid.
     * @throws QueryException|JsonEncodingException If the rent update or review notice cannot be persisted.
     * @throws JsonException If the payment command cannot be encoded.
     * @throws ModelNotFoundException If the bridge command disappears before diagnostics can be recorded.
     * @throws PDOException If the rent transaction cannot begin, commit, or roll back.
     * @throws Throwable If a model lifecycle listener or a notification after-commit callback fails.
     */
    private function process(int $houseId, array $terms, ?int $userId = null): bool
    {
        $command = $this->database->connection('app')->transaction(function () use (
            $houseId, $terms, $userId,
        ): ?GameBridgeOperation {
            $house = GameHouse::query()->where($this->houses->getScope())->whereNull('source_missing_at')
                ->whereNotNull('owner_id')->where('market_held', false)->lockForUpdate()->find($houseId);
            if ($house === null || $this->bills->hasPendingDisposition($house)) {
                return null;
            }
            $payer = $this->payers->getPayer($house);
            if ($payer === null || ($userId !== null && $payer['user'] !== $userId)) {
                return null;
            }
            $bill = $this->bills->prepare($house, $terms, $userId !== null);
            if ($bill === null || ! $this->shouldQueue($house, $bill, $payer['guild'], $userId !== null)) {
                return null;
            }

            return $this->queue($bill, $house, $payer, $terms['interval_seconds']);
        }, 3);
        if ($command !== null) {
            $this->reconcile->run($command);

            return true;
        }

        return false;
    }

    /**
     * Stop automatic retries at the limit and wait out protection before changing the disposition.
     *
     * @throws QueryException|JsonEncodingException If persisting the bill state or review notice fails.
     * @throws Throwable If a rent or outbox model listener or notification dispatch hook fails.
     */
    private function shouldQueue(GameHouse $house, HouseRentBill $bill, string $guild, bool $manual): bool
    {
        if ($bill->pending_command_id !== null) {
            return false;
        }
        $state = $this->policy->getExpiredBillState(
            $bill->failures,
            $bill->maximum_attempts,
            $bill->protected_until,
            $guild !== '0',
            time(),
        );
        if ($state !== null) {
            if ($bill->state !== $state) {
                $bill->update(['state' => $state, 'next_attempt_at' => null]);
                if ($state === 'review') {
                    $this->guildReview->queue($house, $bill);
                }
            }

            return false;
        }

        return $manual || ($bill->next_attempt_at ?? PHP_INT_MAX) <= time();
    }

    /**
     * Record an immutable debit envelope and its pending attempt.
     *
     * @param  array{character: GameCharacter, guild: string, user: int|null}  $payer
     *
     * @throws InvalidArgumentException If the source configuration is invalid.
     * @throws JsonException If the command payload cannot be encoded.
     * @throws QueryException If the command, attempt, or bill update cannot be persisted.
     * @throws Throwable If a bridge or rent model lifecycle listener fails.
     */
    private function queue(
        HouseRentBill $bill,
        GameHouse $house,
        array $payer,
        int $nextIntervalSeconds,
    ): GameBridgeOperation {
        $character = $payer['character'];
        $id = (string) Str::ulid();
        $remainingAttempts = $bill->getRemainingAutomaticAttempts();
        $warningDelay = $remainingAttempts > 1 ? $bill->retry_seconds : 0;
        $warn = $bill->maximum_warnings > 0
            && ($bill->failures < $bill->maximum_warnings || $remainingAttempts === 1);
        $payload = json_encode(['houseId' => $house->external_id, 'playerId' => $character->external_character_id,
            'accountId' => $character->external_account_id, 'amount' => (string) $bill->amount,
            'guildId' => $payer['guild'], 'ownershipRevision' => $house->ownership_revision ?? '0',
            'intervalSeconds' => (string) $nextIntervalSeconds,
            'warn' => $warn ? '1:'.$warningDelay : '0'], JSON_THROW_ON_ERROR);
        $command = GameBridgeOperation::query()->create([...$this->houses->getScope(), 'id' => $id,
            'user_id' => $payer['user'], 'operation' => self::OPERATION, 'payload' => $payload,
            'payload_hash' => hash('sha256', $payload), 'expires_at' => time() + 120]);
        $bill->attempts()->create(['bridge_operation_id' => $id, 'payer_id' => $character->external_character_id,
            'payer_name' => $character->name, 'payer_account_id' => $character->external_account_id,
            'public_user_id' => $payer['user'], 'state' => 'pending']);
        $bill->update(['pending_command_id' => $id]);

        return $command;
    }
}
