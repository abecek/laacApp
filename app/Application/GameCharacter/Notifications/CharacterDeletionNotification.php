<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Notifications;

use App\Models\GameDriver\GameCharacterDeletion;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class CharacterDeletionNotification extends Notification
{
    public function __construct(private readonly GameCharacterDeletion $request, private readonly string $event) {}

    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /** Describe only the confirmed transition, not an attempted source write. */
    public function toMail(object $notifiable): MailMessage
    {
        unset($notifiable);
        $subject = match ($this->event) {
            'cancelled' => __('Character deletion cancelled'),
            'completed' => __('Character deletion completed'),
            default => __('Character deletion scheduled'),
        };
        $message = match ($this->event) {
            'cancelled' => __('The scheduled deletion of your character has been cancelled by support.'),
            'completed' => __('Your character has been permanently deleted.'),
            default => __('Your character is scheduled for permanent deletion.'),
        };
        $mail = (new MailMessage)->subject($subject)
            ->line(e($this->request->character_name))
            ->line($message);
        if ($this->event === 'scheduled') {
            $mail->line(__('Deletion date').': '.$this->request->due_at->format('Y-m-d H:i').' UTC')
                ->line(__('You cannot cancel this yourself. Contact support by opening a ticket.'));
        }

        return $mail->action(__('My Account'), route('account.dashboard'));
    }
}
