<?php

declare(strict_types=1);

namespace App\Application\Account\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class RecoveryKeyEmailChangedNewNotification extends Notification
{
    public function __construct(
        private readonly string $oldEmail,
        private readonly Carbon $changedAt,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('Your LAAC account email was changed')
            ->greeting('Hello '.$user->nickname)
            ->line('Your account email was changed with a recovery key at '.$this->changedAt->format('Y-m-d H:i:s T').'.')
            ->line('Previous email: '.$this->oldEmail)
            ->line('New email: '.$user->email)
            ->line('Please verify this email address before logging in again.');
    }
}
