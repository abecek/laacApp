<?php

declare(strict_types=1);

namespace App\Application\GameBan\Notifications;

use App\Models\GameBan\GameBanNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class GameAccountBanNotification extends Notification
{
    public function __construct(private readonly GameBanNotification $event) {}

    /** Deliver only by mail; never expose moderation details through public notification channels. */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /** Build an escaped Laravel mail message from the private event snapshot, with an absolute account link. */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);
        $imposed = $this->event->event === 'imposed';
        $shortened = $this->event->event === 'shortened';
        $mail = (new MailMessage)
            ->subject(match ($this->event->event) {
                'imposed' => 'Your game account has been banned',
                'shortened' => 'Your game account ban has been shortened',
                default => 'Your game account ban has been lifted',
            })
            ->line(match ($this->event->event) {
                'imposed' => 'A ban has been imposed on your game account.',
                'shortened' => 'A ban on your game account has been shortened. The ban still applies.',
                default => 'A ban on your game account was removed.',
            })
            ->line('Ban started: '.gmdate('Y-m-d H:i:s', $this->event->banned_at).' UTC')
            ->line('Ban reason: '.e($this->event->reason ?? 'Unavailable'));
        if ($this->event->moderator_name !== null) {
            $label = match ($this->event->event) {
                'imposed' => 'Banned by: ', 'shortened' => 'Shortened by: ', default => 'Lifted by: ',
            };
            $mail->line($label.e($this->event->moderator_name));
        }
        if ($imposed) {
            $mail->line('Ban expires: '.$this->expiryLabel($this->event->expires_at));
        }
        if ($shortened) {
            $mail->line('Previous expiry: '.$this->expiryLabel($this->event->previous_expires_at))
                ->line('New expiry: '.$this->expiryLabel($this->event->expires_at));
        }

        return $mail->line('Sign in to review your current account status. Other account restrictions may still apply.')
            ->action('My Account', route('account.dashboard'));
    }

    /** Preserve permanent/null semantics consistently for both deadlines. */
    private function expiryLabel(?int $expiry): string
    {
        return $expiry === 0 ? 'Permanent'
            : ($expiry === null ? 'Unavailable' : gmdate('Y-m-d H:i:s', $expiry).' UTC');
    }
}
