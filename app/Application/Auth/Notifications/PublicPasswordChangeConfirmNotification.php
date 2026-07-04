<?php

declare(strict_types=1);

namespace App\Application\Auth\Notifications;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PublicPasswordChangeConfirmNotification extends Notification
{
    /**
     * Carry the raw token only long enough to build the confirmation URL.
     */
    public function __construct(
        private readonly string $rawToken,
        private readonly DateTimeInterface $expiresAt,
    ) {}

    /**
     * Send password change confirmation links through mail for the current foundation milestone.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Build a confirmation email whose link only opens a confirmation page until POSTed by the user.
     */
    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $user */
        $user = $notifiable;

        return (new MailMessage)
            ->subject('Confirm your LAAC password change')
            ->greeting('Hello '.$user->nickname)
            ->line('A password change was requested for your account.')
            ->line('This confirmation link expires at '.$this->expiresAt->format('Y-m-d H:i:s T').'.')
            ->action('Confirm password change', $this->confirmationUrl($user))
            ->line('If you did not request this password change, you can ignore this email.');
    }

    /**
     * Generate the public confirmation URL containing the one-time raw token.
     */
    private function confirmationUrl(User $user): string
    {
        return route('account.password.confirm.show', [
            'user' => $user->getKey(),
            'token' => $this->rawToken,
        ]);
    }
}
