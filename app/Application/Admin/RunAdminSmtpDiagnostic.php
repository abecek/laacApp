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
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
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

        [$outcome, $smtpCode] = $this->send($actor->email);
        $context = ['result' => $outcome];
        if ($smtpCode !== null) {
            $context['failure_category'] = "smtp_{$smtpCode}";
        }
        $this->activity->record($actor, AdminUserActivityType::SmtpSendingTested, context: $context);

        return [
            'successful' => $outcome === 'accepted',
            'message' => match ($outcome) {
                'accepted' => 'The SMTP server accepted the test email. Check your inbox.',
                'not_configured' => 'The default mailer must use SMTP to run this test.',
                'smtp_rejected' => "The SMTP server rejected the test email (SMTP {$smtpCode}). Check the mail logs.",
                'transport_failed' => 'The SMTP session failed without a rejection code. Check the connection and TLS.',
                default => 'LAAC could not send the test email. Check the application mail configuration and logs.',
            },
        ];
    }

    /**
     * Use the default mailer's SMTP settings with a short socket timeout and a fixed recipient.
     *
     * @return array{'accepted'|'not_configured'|'smtp_rejected'|'transport_failed'|'failed', int|null}
     */
    private function send(string $email): array
    {
        try {
            $name = $this->config->get('mail.default');
            $config = $this->config->get("mail.mailers.{$name}", []);
            $settings = (new ConfigurationUrlParser)->parseConfiguration($config);
            $transport = $settings['driver'] ?? $settings['transport'] ?? null;

            if (! in_array($transport, ['smtp', 'smtps'], true)) {
                return ['not_configured', null];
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

            return [$message !== null ? 'accepted' : 'failed', null];
        } catch (TransportExceptionInterface $error) {
            $code = $error->getCode();

            return $code >= 400 && $code <= 599 ? ['smtp_rejected', $code] : ['transport_failed', null];
        } catch (Throwable) {
            return ['failed', null];
        }
    }
}
