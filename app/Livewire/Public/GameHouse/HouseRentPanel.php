<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameHouse;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameHouse\HouseConfiguration;
use App\Application\GameHouse\ReadHouseOwnership;
use App\Application\GameHouse\Rent\AdvanceHouseRent;
use App\Application\GameHouse\Rent\HouseRentConfiguration;
use App\Application\GameHouse\Rent\PrepareHouseRentBill;
use App\Application\GameHouse\Rent\ReadGuildHousePremium;
use App\Application\GameHouse\Rent\ResolveHouseRentPayer;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HousePossessionCase;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") The panel combines scoped rent and guild visibility. */
final class HouseRentPanel extends Component
{
    #[Locked]
    public int $houseId;

    public ?string $rentFeedback = null;

    /**
     * Recheck current ownership and account status on payment submission.
     *
     * @throws HttpException If the user cannot submit a payment.
     * @throws GameDriverOperationException If the configured game driver cannot initialize.
     * @throws InvalidArgumentException If the rent or source configuration is invalid.
     * @throws QueryException|JsonEncodingException If the rent update or review notice cannot be persisted.
     * @throws JsonException If the payment command cannot be encoded.
     * @throws ModelNotFoundException If the bridge command disappears before diagnostics can be recorded.
     * @throws PDOException If the rent transaction cannot begin, commit, or roll back.
     * @throws Throwable If a model lifecycle listener or a notification after-commit callback fails.
     */
    public function payOverdueRent(AdvanceHouseRent $rent): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail()
            && $user->status === PublicUserStatus::Active, 403);
        try {
            $this->rentFeedback = $rent->pay($this->houseId, $user)
                ? 'Rent payment is awaiting game confirmation.'
                : 'There is no overdue rent available to pay.';
        } catch (GameBridgeException $exception) {
            $message = $exception->getMessage();
            $this->rentFeedback = $message === AdvanceHouseRent::PAYMENT_COOLDOWN_MESSAGE ? null : $message;
        }
    }

    /**
     * Keep payment controls and premium warnings private to the current payer.
     *
     * @throws InvalidArgumentException If the source scope or feature configuration is invalid.
     * @throws QueryException If ownership, membership, or rent status cannot be read.
     * @throws Throwable If a relevant model retrieval listener fails.
     */
    public function render(
        HouseConfiguration $houses,
        HouseRentConfiguration $rent,
        ResolveHouseRentPayer $payers,
        AdvanceHouseRent $payments,
        ReadHouseOwnership $ownership,
        GuildActorAccess $guildAccess,
        ReadGuildHousePremium $guildPremium,
        PrepareHouseRentBill $bills,
    ): View {
        $user = auth()->user();
        $candidate = $this->getCandidate($user, $houses, $rent);
        $payer = $candidate !== null ? $payers->getPayer($candidate) : null;
        $isPayer = $user instanceof User && ($payer['user'] ?? null) === $user->id;
        $visibleHouse = $this->getVisibleHouse($user, $candidate, $isPayer, $ownership, $guildAccess);
        $house = $rent->isEnabled() ? $visibleHouse : null;
        $premiumUntil = $this->getPremiumDeadline($isPayer ? $candidate : null, $rent, $payers);

        $canPay = $isPayer && $house !== null && $bills->isManualPaymentAvailable($house);
        $paymentThrottled = $canPay && $payments->isManualPaymentThrottled($this->houseId, $user);

        return view('livewire.public.game-house.house-rent-panel', [
            'house' => $house,
            'premiumUntil' => $premiumUntil,
            'guildPremiumCase' => $this->getGuildPremiumCase($visibleHouse, $rent, $guildPremium),
            'isPayer' => $isPayer,
            'canPay' => $canPay,
            'paymentThrottled' => $paymentThrottled,
            'paymentCooldownMessage' => AdvanceHouseRent::PAYMENT_COOLDOWN_MESSAGE,
        ]);
    }

    /** Load only the requested house for a verified account with an enabled feature. */
    private function getCandidate(mixed $user, HouseConfiguration $houses, HouseRentConfiguration $rent): ?GameHouse
    {
        if (! $user instanceof User || ! $user->hasVerifiedEmail()
            || (! $rent->isEnabled() && ! $rent->isOwnershipPremiumRequired())) {
            return null;
        }

        return GameHouse::query()->where($houses->getScope())->whereNull('source_missing_at')
            ->when($rent->isEnabled(), fn ($query) => $query->with('activeRentBill'))
            ->find($this->houseId);
    }

    /**
     * Show guild arrears to members and payment details to the payer.
     *
     * @throws QueryException If the guild or membership cannot be read.
     */
    private function getVisibleHouse(
        mixed $user,
        ?GameHouse $candidate,
        bool $isPayer,
        ReadHouseOwnership $ownership,
        GuildActorAccess $guildAccess,
    ): ?GameHouse {
        if ($candidate === null || ! $user instanceof User || $user->status !== PublicUserStatus::Active) {
            return null;
        }

        return $isPayer || $this->isGuildMember($user, $candidate, $ownership, $guildAccess) ? $candidate : null;
    }

    /** Reveal the guild warning only for a house already visible to the viewer. */
    private function getGuildPremiumCase(
        ?GameHouse $candidate,
        HouseRentConfiguration $rent,
        ReadGuildHousePremium $guildPremium,
    ): ?HousePossessionCase {
        return $candidate !== null && $rent->isOwnershipPremiumRequired()
            ? $guildPremium->getCurrent($candidate)
            : null;
    }

    /** Read only the warning tied to the current ownership revision. */
    private function getPremiumDeadline(
        ?GameHouse $house,
        HouseRentConfiguration $rent,
        ResolveHouseRentPayer $payers,
    ): ?int {
        if ($house === null || ! $rent->isOwnershipPremiumRequired()) {
            return null;
        }

        return $house->possessionCases()
            ->where('ownership_key', $payers->getOwnershipKey($house))
            ->where('reason', 'premium')
            ->whereIn('state', ['protected', 'pending'])
            ->latest('event_at')
            ->first()?->protected_until;
    }

    /**
     * Keep guild rent status private when membership cannot be established.
     *
     * @throws QueryException If the guild projection or memberships cannot be read.
     */
    private function isGuildMember(
        User $user,
        GameHouse $house,
        ReadHouseOwnership $ownership,
        GuildActorAccess $access,
    ): bool {
        $guild = $ownership->getOwningGuild($house);
        if ($guild === null) {
            return false;
        }
        try {
            return $access->role($user, $guild) !== 'outsider';
        } catch (AuthorizationException) {
            return false;
        }
    }
}
