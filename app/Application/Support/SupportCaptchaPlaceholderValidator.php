<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Support\Data\CreateSupportTicketData;
use Illuminate\Validation\ValidationException;

class SupportCaptchaPlaceholderValidator
{
    public function __construct(
        private readonly SupportConfiguration $supportConfig,
    ) {}

    /**
     * Keep a clean boundary for a future CAPTCHA provider without coupling Milestone 7.0 to one implementation.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function validate(CreateSupportTicketData $data): void
    {
        if (! $this->supportConfig->captchaEnabled()) {
            return;
        }

        if ($data->captchaResponse !== null && trim($data->captchaResponse) !== '') {
            return;
        }

        throw ValidationException::withMessages([
            'captchaResponse' => 'Please complete the CAPTCHA challenge and try again.',
        ]);
    }
}
