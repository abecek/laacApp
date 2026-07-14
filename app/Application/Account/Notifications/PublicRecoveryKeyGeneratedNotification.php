<?php

declare(strict_types=1);

namespace App\Application\Account\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class PublicRecoveryKeyGeneratedNotification extends Notification
{
    public function __construct(
        private readonly Carbon $generatedAt,
    ) {}

    /**
     * Send a security notice whenever a public recovery key is generated.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Build a security email without including the raw recovery key.
     */
    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('Your LAAC recovery key was generated')
            ->greeting('Hello '.$user->nickname)
            ->line('A recovery key was generated for your account at '.$this->generatedAt->format('Y-m-d H:i:s T').'.')
            ->line('If you generated this recovery key, no further action is required.')
            ->line('If you did not generate this recovery key, contact support immediately.')
            ->action('Contact Support', route('account.support.create'));
    }
}
