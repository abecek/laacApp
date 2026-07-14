<?php

declare(strict_types=1);

namespace App\Application\Account\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class RecoveryKeyEmailChangedOldNotification extends Notification
{
    public function __construct(
        private readonly User $user,
        private readonly string $oldEmail,
        private readonly string $newEmail,
        private readonly Carbon $changedAt,
        private readonly string $reportUrl,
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
        unset($notifiable);

        return (new MailMessage)
            ->subject('Your LAAC account email was changed')
            ->greeting('Hello '.$this->user->nickname)
            ->line('Your account email was changed with a recovery key at '.$this->changedAt->format('Y-m-d H:i:s T').'.')
            ->line('Previous email: '.$this->oldEmail)
            ->line('New email: '.$this->newEmail)
            ->line('If you did not request this change, report it to support immediately.')
            ->action('This was not me', $this->reportUrl);
    }
}
