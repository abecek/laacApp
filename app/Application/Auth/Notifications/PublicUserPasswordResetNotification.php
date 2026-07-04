<?php

declare(strict_types=1);

namespace App\Application\Auth\Notifications;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PublicUserPasswordResetNotification extends Notification
{
    /**
     * Carry the raw token only long enough to build the reset URL.
     */
    public function __construct(
        private readonly string $rawToken,
        private readonly DateTimeInterface $expiresAt,
    ) {}

    /**
     * Send reset links through mail for the current foundation milestone.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Build a reset email whose link opens the new password form instead of changing credentials by GET.
     */
    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('Reset your LAAC password')
            ->greeting('Hello '.$user->nickname)
            ->line('A password reset was requested for your account.')
            ->line('This reset link expires at '.$this->expiresAt->format('Y-m-d H:i:s T').'.')
            ->action('Reset password', $this->resetUrl($user))
            ->line('If you did not request a password reset, you can ignore this email.');
    }

    /**
     * Generate the public reset URL containing the one-time raw token.
     */
    private function resetUrl(User $user): string
    {
        return route('password.reset', [
            'user' => $user->getKey(),
            'token' => $this->rawToken,
        ]);
    }
}
