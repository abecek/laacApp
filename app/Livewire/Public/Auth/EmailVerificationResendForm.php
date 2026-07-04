<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Auth\ResendPublicUserEmailVerification;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

final class EmailVerificationResendForm extends Component
{
    public string $email = '';

    public ?string $statusMessage = null;

    public ?string $rateLimitMessage = null;

    /**
     * Render a neutral email verification resend form.
     */
    public function render(): View
    {
        return view('livewire.public.auth.email-verification-resend-form');
    }

    /**
     * Request a new activation link without revealing whether the email belongs to an account.
     *
     * @throws ValidationException
     * @throws Throwable
     */
    public function resend(
        PublicAuthRateLimiter $rateLimiter,
        ResendPublicUserEmailVerification $resendVerification,
    ): void {
        $this->statusMessage = null;
        $this->rateLimitMessage = null;

        $validatedInput = $this->validate([
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
            ],
        ]);

        try {
            $rateLimiter->hitVerificationResend(request()->ip(), (string) $validatedInput['email']);
        } catch (PublicAuthRateLimitExceededException $exception) {
            $this->rateLimitMessage = $exception->getMessage();

            return;
        }

        try {
            $this->statusMessage = $resendVerification->resend((string) $validatedInput['email']);
            $this->email = '';
        } catch (PublicAuthRateLimitExceededException $exception) {
            $this->rateLimitMessage = $exception->getMessage();
        }
    }
}
