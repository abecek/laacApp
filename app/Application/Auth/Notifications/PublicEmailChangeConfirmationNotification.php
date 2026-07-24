<?php

declare(strict_types=1);

namespace App\Application\Auth\Notifications;

use App\Models\Auth\UserEmailChangeRequest;
use DateTimeInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 */
final class PublicEmailChangeConfirmationNotification extends Notification
{
    public function __construct(
        private readonly UserEmailChangeRequest $request,
        private readonly string $rawToken,
        private readonly DateTimeInterface $expiresAt,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Send the new mailbox a one-time confirmation link that does not mutate on GET.
     */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);

        return (new MailMessage)
            ->subject('Confirm your new LAAC email address')
            ->line('A LAAC account requested to use this email address.')
            ->line('The current account email remains unchanged until you confirm.')
            ->line('This link expires at '.$this->expiresAt->format('Y-m-d H:i:s T').'.')
            ->action('Review email change', route('account.email.confirm.show', [
                'emailChangeRequest' => $this->request,
                'token' => $this->rawToken,
            ]))
            ->line('If you did not expect this message, you can ignore it.');
    }
}
