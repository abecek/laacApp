<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use App\Application\ItemShop\ShopPurchaseAccess;
use App\Domain\ItemShop\PointPaymentState;
use App\Models\ItemShop\ShopPointPack;
use App\Models\ItemShop\ShopPointPayment;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class StartPointCheckout
{
    private const int WALLET_MODE_LOCK_SECONDS = 30;

    private const int WALLET_MODE_LOCK_WAIT_SECONDS = 5;

    private const int CHECKOUT_LIFETIME_HOURS = 1;

    private const int INITIAL_RECONCILIATION_DELAY_MINUTES = 2;

    public function __construct(
        private DatabaseManager $database,
        private PointPaymentGateways $gateways,
        private PointPaymentJournal $journal,
        private PointPackOffers $offers,
        private ShopPurchaseAccess $access,
    ) {}

    /**
     * Snapshot the pack under a lock and start a recoverable session with the selected provider.
     *
     * @throws ValidationException When the provider, accepted quote or buyer is no longer eligible.
     */
    public function start(User $buyer, int $packId, PointCheckoutQuote $quote): ?string
    {
        $this->access->assertCanBuy($buyer, 'payment', 'Point purchases are unavailable.');
        $gateway = $this->gateways->getAvailable($buyer->country_code)[$quote->gateway] ?? null;
        if ($gateway === null || ! Str::isUuid($quote->key)) {
            throw ValidationException::withMessages(['payment' => __('Point purchases are unavailable.')]);
        }

        if (! $gateway->supportsQuote($quote->amount, $quote->currency)) {
            throw ValidationException::withMessages([
                'payment' => __('The selected gateway cannot process this price.'),
            ]);
        }

        if ($quote->mode !== $gateway->getMode()) {
            throw ValidationException::withMessages([
                'payment' => __('The payment mode changed. Review the offer again.'),
            ]);
        }

        $payment = $this->getPayment($buyer->id, $packId, $quote, $gateway);

        if ($payment->state !== PointPaymentState::Pending || $payment->checkout_expires_at->isPast()) {
            return null;
        }

        try {
            return $this->ensureSession($payment, $gateway);
        } catch (PaymentGatewayException) {
            throw ValidationException::withMessages([
                'payment' => __('Checkout is temporarily unavailable. Try again shortly.'),
            ]);
        }
    }

    /**
     * Bind the provider reference once, even if a webhook recovers the same session first.
     *
     * @throws PaymentGatewayException When the provider cannot supply a valid session.
     */
    public function ensureSession(ShopPointPayment $payment, PointPaymentGateway $gateway): ?string
    {
        if ($payment->gateway !== $gateway->getKey()) {
            throw new PaymentGatewayException('The payment belongs to a different gateway.');
        }

        $session = $gateway->checkout($payment);
        $bound = ShopPointPayment::query()->whereKey($payment->id)->whereNull('provider_session_id')
            ->update(['provider_session_id' => $session['id']]);
        if ($bound === 1) {
            $this->journal->record($payment, 'checkout_created');
        }

        return $session['url'];
    }

    /**
     * Lock and revalidate the account before reusing or creating a payment.
     *
     * @throws ValidationException When the quote or buyer is unavailable, or the wallet mode cannot be reserved.
     * @throws Throwable
     */
    private function getPayment(
        int $buyerId,
        int $packId,
        PointCheckoutQuote $quote,
        PointPaymentGateway $gateway,
    ): ShopPointPayment {
        $usesWallet = $gateway->usesWallet($quote->mode);
        $resolve = fn (): ShopPointPayment => $this->database->connection('app')->transaction(
            fn (): ShopPointPayment => $this->resolvePurchase($buyerId, $packId, $quote, $usesWallet),
            3,
        );

        if (! $usesWallet) {
            return $resolve();
        }

        // Concurrent purchases by different buyers must agree on how this wallet is funded.
        try {
            return Cache::lock('shop-point-payment:wallet-mode', self::WALLET_MODE_LOCK_SECONDS)
                ->block(self::WALLET_MODE_LOCK_WAIT_SECONDS, $resolve);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['payment' => __('Point purchases are unavailable.')]);
        }
    }

    /**
     * Reuse an idempotency key only for the same provider and quote.
     *
     * @throws ValidationException When the active account or accepted offer changed.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Wallet credit is part of the checkout snapshot.
     */
    private function resolvePurchase(
        int $buyerId,
        int $packId,
        PointCheckoutQuote $quote,
        bool $usesWallet,
    ): ShopPointPayment {
        $buyer = User::query()->lockForUpdate()->findOrFail($buyerId);
        $this->access->assertCanBuy($buyer, 'payment', 'Point purchases are unavailable.');

        if (! $this->gateways->isCountryAllowed($quote->gateway, $buyer->country_code)) {
            throw ValidationException::withMessages(['payment' => __('Point purchases are unavailable.')]);
        }

        $previous = ShopPointPayment::query()->where('buyer_id', $buyerId)->where('checkout_key', $quote->key)->first();
        if ($previous === null) {
            $offer = $this->getAcceptedOffer($buyer, $packId, $quote->amount, $quote->points, $quote->currency);

            return $this->create($buyer->id, $quote, $offer, $usesWallet);
        }

        $accepted = [$quote->gateway, $quote->mode, $packId, $quote->amount, $quote->points, $quote->currency];
        $saved = [
            $previous->gateway, $previous->mode, $previous->shop_point_pack_id,
            $previous->amount, $previous->points, $previous->currency,
        ];
        if ($accepted !== $saved) {
            throw ValidationException::withMessages(['payment' => __('Reload the page to try again.')]);
        }

        return $previous;
    }

    /** Recalculate the regional price using the locked account and pack. */
    private function getAcceptedOffer(
        User $buyer,
        int $packId,
        int $amount,
        int $points,
        string $currency,
    ): PointPackOffer {
        $pack = ShopPointPack::query()->where('is_active', true)->lockForUpdate()->find($packId);
        $offer = $pack === null ? null : $this->offers->getOffer($pack, $buyer->country_code, app()->getLocale());
        if ($offer === null || $offer->amount !== $amount || $offer->points !== $points
            || $offer->currency !== $currency) {
            throw ValidationException::withMessages(['payment' => __('The offer changed. Review it again.')]);
        }

        return $offer;
    }

    /**
     * Create the immutable checkout snapshot after verifying the currently displayed quote.
     *
     * @throws ValidationException When this database already credits the wallet in a different mode.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Wallet credit is part of the checkout snapshot.
     */
    private function create(
        int $buyerId,
        PointCheckoutQuote $quote,
        PointPackOffer $offer,
        bool $usesWallet,
    ): ShopPointPayment {
        $mode = $quote->mode;
        $otherWalletMode = $usesWallet && ShopPointPayment::query()
            ->where('uses_wallet', true)->where('mode', '!=', $mode)->exists();
        if ($otherWalletMode) {
            throw ValidationException::withMessages(['payment' => __('Point purchases are unavailable.')]);
        }

        $id = (string) Str::ulid();
        $payment = ShopPointPayment::query()->create([
            'id' => $id,
            'user_id' => $buyerId,
            'buyer_id' => $buyerId,
            'shop_point_pack_id' => $offer->id,
            'checkout_key' => $quote->key,
            'pack_name' => $offer->name,
            'pack_description' => $offer->description,
            'fixed_currency' => true,
            'gateway' => $quote->gateway,
            'mode' => $mode,
            'uses_wallet' => $usesWallet,
            'points' => $offer->points,
            'amount' => $offer->amount,
            'currency' => $offer->currency,
            'state' => PointPaymentState::Pending,
            'return_url' => public_route('account.point-purchases', ['payment' => $id]),
            'checkout_expires_at' => now()->addHours(self::CHECKOUT_LIFETIME_HOURS),
            'next_check_at' => now()->addMinutes(self::INITIAL_RECONCILIATION_DELAY_MINUTES),
        ]);
        $this->journal->record($payment, 'purchase_created');

        return $payment;
    }
}
