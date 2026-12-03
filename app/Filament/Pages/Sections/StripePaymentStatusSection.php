<?php

declare(strict_types=1);

namespace App\Filament\Pages\Sections;

use App\Application\ItemShop\Payments\Stripe\StripePaymentConfiguration;
use App\Application\ItemShop\Payments\Stripe\TestStripeConnection;
use App\Application\ItemShop\ViewModels\PointPaymentPresentation;
use App\Domain\ItemShop\StripeConnectionStatus;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class StripePaymentStatusSection
{
    public function __construct(
        private StripePaymentConfiguration $configuration,
        private TestStripeConnection $diagnostic,
        private PointPaymentPresentation $presentation,
    ) {}

    /** Show the selected mode and run the external probe only on request. */
    public function make(bool $canProbe): Section
    {
        $mode = $this->presentation->getModeLabel($this->configuration->getMode());

        return Section::make('Stripe')
            ->key('stripeStatus')
            ->visible($this->diagnostic->isEnabled(...))
            ->headerActions([
                Action::make('testStripeConnection')
                    ->label(__('Test Stripe connection'))
                    ->visible(fn (): bool => $canProbe && $this->diagnostic->isEnabled())
                    ->action($this->testConnection(...)),
            ])
            ->schema([Text::make(__('Stripe mode: :mode', ['mode' => $mode]))]);
    }

    /** Explain exactly which part of the payment configuration the test checked. */
    private function testConnection(): void
    {
        $status = $this->diagnostic->run();
        $notification = Notification::make()->title($status === StripeConnectionStatus::Ready
            ? __('Stripe connection passed') : __('Stripe connection requires attention'));
        match ($status) {
            StripeConnectionStatus::Ready => $notification->success()->body(
                __('Stripe Checkout read access is working. Verify webhook delivery separately.'),
            ),
            StripeConnectionStatus::InvalidApiKey => $notification->warning()->body(
                __('Configure a Stripe Secret key for the selected mode.'),
            ),
            StripeConnectionStatus::ApiUnavailable => $notification->danger()->body(
                __('Stripe Checkout could not be read. Check the Secret key, Checkout permissions and connection.'),
            ),
            StripeConnectionStatus::WebhookSecretMissing => $notification->warning()->body(
                __('Stripe Checkout read access is working. Configure the webhook signing secret for the selected mode.'),
            ),
        };

        $notification->send();
    }
}
