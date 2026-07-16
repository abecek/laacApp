<?php

declare(strict_types=1);

namespace App\Application\Account\Notifications;

use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 */
class PublicRecoveryKeyChangeActivatedNotification extends Notification
{
    public function __construct(
        private readonly UserRecoveryKeyChangeRequest $changeRequest,
        private readonly string $reportToken,
    ) {}

    /**
     * Send a security notice after a delayed recovery-key change becomes active.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Build an activation notice without including the recovery key material.
     */
    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('Your LAAC recovery key change is now active')
            ->greeting('Hello '.$user->nickname)
            ->line('Your new recovery key became active at '.$this->dateTimeString('activated_at').'.')
            ->line('If you did not request this change, contact support immediately.')
            ->action('This was not me', $this->reportUrl());
    }

    /**
     * Format the notification timestamp through the model's casted attribute value.
     */
    private function dateTimeString(string $attribute): string
    {
        $value = $this->changeRequest->getAttribute($attribute);

        return $value instanceof Carbon ? $value->format('Y-m-d H:i:s T') : 'unknown time';
    }

    /**
     * Build a guest-safe report URL that does not depend on a trusted account session.
     */
    private function reportUrl(): string
    {
        return route('recovery-key.change.report.show', [
            'changeRequest' => $this->changeRequest,
            'token' => $this->reportToken,
        ]);
    }
}
