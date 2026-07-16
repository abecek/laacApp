<?php

declare(strict_types=1);

namespace App\Application\Admin\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PublicUserSuspendedNotice extends Notification
{
    public function __construct(
        private readonly User $user,
        private readonly ?string $supportUrl = null,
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

        $message = (new MailMessage)
            ->subject('Your LAAC account has been suspended')
            ->greeting('Hello '.$this->user->nickname)
            ->line('Your account has been suspended by the administration team.')
            ->line('You cannot log in while the account is suspended.')
            ->line('If you believe this is a mistake, contact support.');

        if ($this->supportUrl !== null) {
            return $message->action('Open support ticket', $this->supportUrl);
        }

        return $message->action('Contact support', route('support.index'));
    }
}
