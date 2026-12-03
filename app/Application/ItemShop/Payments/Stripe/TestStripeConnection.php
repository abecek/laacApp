<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments\Stripe;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\ItemShop\StripeConnectionStatus;
use Illuminate\Auth\Access\AuthorizationException;

final readonly class TestStripeConnection
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private StripePaymentConfiguration $configuration,
        private StripeCheckoutReadProbe $probe,
        private StripeOperationsLogger $logger,
    ) {}

    /** Make the diagnostic available only while the storefront and Stripe are enabled. */
    public function isEnabled(): bool
    {
        return (bool) config('item-shop.enabled') && $this->configuration->isEnabled();
    }

    /**
     * Check credentials in the selected mode and report sanitized diagnostics to the operator.
     *
     * @throws AuthorizationException When a non-super admin requests the diagnostic or it is disabled.
     */
    public function run(): StripeConnectionStatus
    {
        if (! $this->permissions->currentCan(AdminPermissionKey::SystemStatusView)
            || ! $this->permissions->currentAdminUser()?->isSuperAdmin()
            || ! $this->isEnabled()) {
            throw new AuthorizationException;
        }

        $mode = $this->configuration->getMode();
        if (! $this->configuration->hasApiKey($mode)) {
            return StripeConnectionStatus::InvalidApiKey;
        }

        if (! $this->probe->canReadCheckoutSessions($mode)) {
            $this->logger->connectionTestFailed($mode);

            return StripeConnectionStatus::ApiUnavailable;
        }

        return $this->configuration->hasWebhookSecret($mode)
            ? StripeConnectionStatus::Ready : StripeConnectionStatus::WebhookSecretMissing;
    }
}
