<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments\Stripe;

final class StripePaymentConfiguration
{
    /** Both environments retain their own credentials for previously started transactions. */
    public function isConfigured(string $mode): bool
    {
        return $this->hasApiKey($mode) && $this->hasWebhookSecret($mode);
    }

    /** Reject keys for the wrong mode before attempting API requests. */
    public function hasApiKey(string $mode): bool
    {
        $prefix = $mode === 'live' ? 'live' : 'test';
        $key = $this->getApiKey($mode);

        return in_array($mode, ['sandbox', 'live'], true)
            && preg_match("/\A(?:sk|rk)_{$prefix}_[A-Za-z0-9_-]+\z/", $key) === 1;
    }

    /** Check whether the endpoint can attempt local webhook signature verification. */
    public function hasWebhookSecret(string $mode): bool
    {
        $secret = $this->getWebhookSecret($mode);

        return preg_match('/\Awhsec_[A-Za-z0-9_-]+\z/', $secret) === 1;
    }

    public function isEnabled(): bool
    {
        return (bool) config('item-shop.payments.stripe.enabled');
    }

    /** Gate new checkouts independently from the credentials used to settle existing purchases. */
    public function isCheckoutAvailable(): bool
    {
        return $this->isEnabled()
            && $this->isConfigured($this->getMode())
            && ($this->getMode() !== 'live' || ! $this->isSandboxWalletEnabled());
    }

    public function getMode(): string
    {
        return (string) config('item-shop.payments.stripe.mode');
    }

    public function getApiKey(string $mode): string
    {
        return trim((string) config("item-shop.payments.stripe.{$mode}_key"));
    }

    public function getWebhookSecret(string $mode): string
    {
        return trim((string) config("item-shop.payments.stripe.{$mode}_webhook_secret"));
    }

    public function isSandboxWalletEnabled(): bool
    {
        return (bool) config('item-shop.payments.stripe.sandbox_wallet');
    }
}
