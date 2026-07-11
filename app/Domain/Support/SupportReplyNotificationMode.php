<?php

declare(strict_types=1);

namespace App\Domain\Support;

enum SupportReplyNotificationMode: string
{
    case SendEmail = 'send_email';
    case SkipEmail = 'skip_email';

    /**
     * Translate a simple UI checkbox into an explicit reply-delivery intent.
     */
    public static function fromSendEmailFlag(bool $sendEmail): self
    {
        return $sendEmail ? self::SendEmail : self::SkipEmail;
    }

    /**
     * Tell reply workflows whether they should trigger a public-user notification email.
     */
    public function shouldSendEmail(): bool
    {
        return $this === self::SendEmail;
    }
}
