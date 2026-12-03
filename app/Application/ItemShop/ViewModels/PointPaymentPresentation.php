<?php

declare(strict_types=1);

namespace App\Application\ItemShop\ViewModels;

use App\Application\ItemShop\Payments\PointPaymentGateways;
use App\Domain\ItemShop\PointPaymentState;
use App\Models\ItemShop\ShopPointPayment;
use Illuminate\Support\Str;

final readonly class PointPaymentPresentation
{
    public function __construct(private PointPaymentGateways $gateways) {}

    /** Keep removed providers readable in payment history. */
    public function getGatewayLabel(string $key): string
    {
        return $this->gateways->get($key)?->getLabel() ?? str($key)->headline()->toString();
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") Translate the formatted environment name. */
    public function getModeLabel(string $mode): string
    {
        return __(Str::headline($mode));
    }

    public function getStateLabel(PointPaymentState $state): string
    {
        return match ($state) {
            PointPaymentState::Pending => __('Awaiting payment confirmation'),
            PointPaymentState::Expired => __('Payment expired'),
            PointPaymentState::Credited => __('Points credited'),
            PointPaymentState::Refunded => __('Payment reversed'),
            PointPaymentState::Disputed => __('Payment disputed'),
            PointPaymentState::Review => __('Payment under review'),
        };
    }

    public function getBadgeColor(PointPaymentState $state): string
    {
        return match ($state) {
            PointPaymentState::Pending, PointPaymentState::Review => 'warning',
            PointPaymentState::Credited => 'success',
            PointPaymentState::Disputed => 'danger',
            PointPaymentState::Expired, PointPaymentState::Refunded => 'gray',
        };
    }

    /** A simulated credit confirms the Stripe payment without crediting spendable points. */
    public function isSimulatedCredit(ShopPointPayment $payment): bool
    {
        return $payment->mode === 'sandbox' && ! $payment->uses_wallet && $payment->state === PointPaymentState::Credited;
    }

    /** Show checkout progress and simulated credits with the public payment card's labels. */
    public function getPublicStatusLabel(ShopPointPayment $payment): string
    {
        return match (true) {
            $this->isSimulatedCredit($payment) => __('Test payment confirmed'),
            $payment->state === PointPaymentState::Pending && $payment->provider_session_id === null => __('Checkout not started'),
            default => $this->getStateLabel($payment->state),
        };
    }
}
