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
            ->action('Contact Support', route('account.support.create'));
    }

    /**
     * Format the notification timestamp through the model's casted attribute value.
     */
    private function dateTimeString(string $attribute): string
    {
        $value = $this->changeRequest->getAttribute($attribute);

        return $value instanceof Carbon ? $value->format('Y-m-d H:i:s T') : 'unknown time';
    }
}
