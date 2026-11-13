<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Notifications;

use App\Models\GameGuild\GuildRecruitmentRequest;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class GuildInvitationNotification extends Notification
{
    public function __construct(
        private readonly GuildRecruitmentRequest $invitation,
        private readonly string $guildName,
        private readonly string $characterName,
    ) {}

    /** Keep invitation details private to the intended account's email. */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /** Mail links only to an authenticated account page; it cannot accept an invitation without consent. */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);
        $mail = (new MailMessage)->subject('You have received a guild invitation')
            ->line('Your character '.e($this->characterName).' has been invited to '.e($this->guildName).'.')
            ->line('Invited by: '.e($this->invitation->invited_by_character_name ?? 'Unavailable'));
        if ($this->invitation->message !== null && $this->invitation->message !== '') {
            $mail->line('Message: '.e($this->invitation->message));
        }

        return $mail->line('Invitation expires: '.$this->invitation->expires_at?->utc()->format('Y-m-d H:i').' UTC')
            ->line('Sign in to My Account to review and accept or decline this invitation.')
            ->action('Review invitation', route('account.dashboard'));
    }
}
