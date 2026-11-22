<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class GuildNameChangeRequiredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly int $guildId,
        private readonly string $guildName,
        private readonly string $reason,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /** Show only the public explanation supplied for the leader. */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);

        return (new MailMessage)->subject('Your guild must change its name')
            ->line('Administration has required a name change for '.e($this->guildName).'.')
            ->line('Reason: '.e($this->reason))
            ->action('Manage guild', route('account.guilds.manage', ['guildId' => $this->guildId]));
    }
}
