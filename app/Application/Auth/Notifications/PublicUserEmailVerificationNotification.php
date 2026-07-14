<?php

declare(strict_types=1);

namespace App\Application\Auth\Notifications;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PublicUserEmailVerificationNotification extends Notification
{
    /**
     * Carry the raw token only long enough to build the activation URL.
     */
    public function __construct(
        private readonly string $rawToken,
        private readonly DateTimeInterface $expiresAt,
    ) {}

    /**
     * Send email verification links through mail for the current foundation milestone.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Build a plain activation email without logging or storing the raw token elsewhere.
     */
    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('Activate your LAAC account')
            ->greeting('Hello '.$user->nickname)
            ->line('Your account email address is waiting for verification.')
            ->line('This activation link expires at '.$this->expiresAt->format('Y-m-d H:i:s T').'.')
            ->action('Verify email address', $this->verificationUrl($user))
            ->line('If you did not request this email verification, you can ignore this message.');
    }

    /**
     * Generate the public verification URL containing the one-time raw token.
     */
    private function verificationUrl(User $user): string
    {
        return route('verification.verify', [
            'user' => $user->getKey(),
            'token' => $this->rawToken,
        ]);
    }
}
