<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\Message;
use Illuminate\Support\ConfigurationUrlParser;
use Throwable;

class RunAdminSmtpDiagnostic
{
    public function __construct(
        private readonly Repository $config,
        private readonly MailManager $mail,
        private readonly RateLimiter $rateLimiter,
        private readonly RecordAdminUserActivity $activity,
    ) {}

    /**
     * Send one test message to the initiating super admin and audit the sanitized SMTP result.
     *
     * @return array{successful: bool, message: string}
     */
    public function run(AdminUser $actor): array
    {
        if (! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Only a super admin may send an SMTP test message.');
        }

        $key = "admin:{$actor->getKey()}:smtp-diagnostic";

        if ($this->rateLimiter->hit($key, 60) > 1) {
            return ['successful' => false, 'message' => 'Wait one minute between SMTP tests.'];
        }

        $outcome = $this->send($actor->email);
        $this->activity->record($actor, AdminUserActivityType::SmtpSendingTested, context: ['result' => $outcome]);

        return [
            'successful' => $outcome === 'accepted',
            'message' => match ($outcome) {
                'accepted' => 'The SMTP server accepted the test email. Check your inbox.',
                'not_configured' => 'The default mailer must use SMTP to run this test.',
                default => 'SMTP delivery failed. Check the mail server settings and logs.',
            },
        ];
    }

    /**
     * Use the default mailer's SMTP settings with a short socket timeout and a fixed recipient.
     *
     * @return 'accepted'|'not_configured'|'failed'
     */
    private function send(string $email): string
    {
        try {
            $name = $this->config->get('mail.default');
            $config = $this->config->get("mail.mailers.{$name}", []);
            $settings = (new ConfigurationUrlParser)->parseConfiguration($config);
            $transport = $settings['driver'] ?? $settings['transport'] ?? null;

            if (! in_array($transport, ['smtp', 'smtps'], true)) {
                return 'not_configured';
            }

            $settings['transport'] = 'smtp';
            $settings['scheme'] = $settings['driver'] ?? $settings['scheme'] ?? null;
            $settings['timeout'] = 5;
            $from = $settings['from'] ?? $this->config->get('mail.from');

            $mailer = $this->mail->build($settings);
            $mailer->alwaysFrom($from['address'], $from['name'] ?? null);
            $message = $mailer->raw(
                'LAAC sent this test message from the System Status page.',
                fn (Message $message) => $message->to($email)->subject('LAAC SMTP test'),
            );

            return $message !== null ? 'accepted' : 'failed';
        } catch (Throwable) {
            return 'failed';
        }
    }
}
