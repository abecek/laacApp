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
class PublicRecoveryKeyChangeRequestedNotification extends Notification
{
    public function __construct(
        private readonly UserRecoveryKeyChangeRequest $changeRequest,
    ) {}

    /**
     * Send a security notice when delayed recovery-key rotation starts.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Build a delayed-rotation notice without including the pending raw recovery key.
     */
    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('Your LAAC recovery key change was requested')
            ->greeting('Hello '.$user->nickname)
            ->line('A new recovery key was requested at '.$this->dateTimeString('requested_at').'.')
            ->line('The new recovery key will be generated at '.$this->dateTimeString('activates_at').'.')
            ->line('Your current recovery key remains active until then.')
            ->line('If you did not request this change, report it to support immediately.')
            ->action('Review Account Security', route('account.security'));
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
