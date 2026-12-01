<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Notifications;

use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Invite the owner of a pre-existing engine account to set a new password.
 *
 * The raw token is held only long enough to build the URL; the database keeps a digest.
 *
 * @SuppressWarnings("PHPMD.LongClassName")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class GameAccountReconstructionLinkNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $accountName,
        #[SensitiveParameter] private readonly string $rawToken,
        private readonly DateTimeInterface $expiresAt,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Recover your game account'))
            ->line(__('This address is registered to the game account :account.', [
                'account' => $this->accountName,
            ]))
            ->line(__('Set a new password to finish moving the account to the new website.'))
            ->action(__('Recover account'), $this->reconstructionUrl())
            ->line(__('The link expires at :time and can be used once.', [
                'time' => $this->expiresAt->format('Y-m-d H:i:s T'),
            ]))
            ->line(__('Ignore this message if you no longer play. Your password stays unchanged until the link is used.'));
    }

    private function reconstructionUrl(): string
    {
        return public_canonical_route('game-account.reconstruct.show', ['token' => $this->rawToken]);
    }
}
