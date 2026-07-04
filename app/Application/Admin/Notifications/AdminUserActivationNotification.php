<?php

declare(strict_types=1);

namespace App\Application\Admin\Notifications;

use App\Application\Admin\AdminPanelPath;
use App\Models\AdminUser;
use DateTimeInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminUserActivationNotification extends Notification
{
    /**
     * Carry the raw token only long enough to build the activation URL.
     */
    public function __construct(
        private readonly string $rawToken,
        private readonly DateTimeInterface $expiresAt,
    ) {}

    /**
     * Send admin activation links through mail.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        unset($notifiable);

        return ['mail'];
    }

    /**
     * Build a plain admin activation email without logging or storing the raw token elsewhere.
     */
    public function toMail(object $notifiable): MailMessage
    {
        /** @var AdminUser $adminUser */
        $adminUser = $notifiable;

        return (new MailMessage)
            ->subject('Activate your LAAC admin account')
            ->greeting('Hello '.$adminUser->nickname)
            ->line('An administrator has created a LAAC admin account for you.')
            ->line('This activation link expires at '.$this->expiresAt->format('Y-m-d H:i:s T').'.')
            ->action('Activate admin account', $this->activationUrl($adminUser))
            ->line('If you did not expect admin access, you can ignore this email.');
    }

    /**
     * Generate the admin activation URL containing the one-time raw token.
     */
    private function activationUrl(AdminUser $adminUser): string
    {
        return route('admin.activation.activate', [
            'adminPanelPath' => app(AdminPanelPath::class)->path(),
            'adminUser' => $adminUser->getKey(),
            'token' => $this->rawToken,
        ]);
    }
}
