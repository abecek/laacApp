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
class PublicRecoveryKeyChangeCancelledNotification extends Notification
{
    public function __construct(
        private readonly UserRecoveryKeyChangeRequest $changeRequest,
    ) {}

    /**
     * Send a notice after support/admin stops a pending recovery-key change.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Build a cancellation notice without exposing support internals.
     */
    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('Your LAAC recovery key change was stopped')
            ->greeting('Hello '.$user->nickname)
            ->line('The pending recovery key change was stopped at '.$this->dateTimeString('cancelled_at').'.')
            ->line('Your current recovery key remains active.');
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
