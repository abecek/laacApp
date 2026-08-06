<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Auth\Exceptions\CurrentPasswordInvalidException;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Auth\RequestPublicUserPasswordChange;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

final class PasswordChangeForm extends Component
{
    public string $currentPassword = '';

    public string $password = '';

    public string $passwordConfirmation = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    /**
     * Render the authenticated password change request form.
     */
    public function render(): View
    {
        return view('livewire.public.auth.password-change-form');
    }

    /**
     * Request a confirmation email without immediately changing the stored password.
     */
    public function requestPasswordChange(
        PublicAuthRateLimiter $rateLimiter,
        RequestPublicUserPasswordChange $passwordChange,
    ): void {
        $this->statusMessage = null;
        $this->errorMessage = null;

        $validatedInput = $this->validate([
            'currentPassword' => ['required', 'string', 'max:255'],
            'password' => ['required', new Password(8)],
            'passwordConfirmation' => ['required', 'same:password'],
        ]);

        /** @var User $user */
        $user = request()->user();

        try {
            $rateLimiter->hitPasswordChangeRequest((int) $user->getKey(), request()->ip());
            $passwordChange->request(
                $user,
                (string) $validatedInput['currentPassword'],
                (string) $validatedInput['password'],
            );
        } catch (
            PublicAuthRateLimitExceededException|CurrentPasswordInvalidException|GameAccountOperationException $exception
        ) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->resetForm();
        $this->statusMessage = 'We sent a confirmation link to your email address. Your password will change only after you confirm that link.';
    }

    /**
     * Clear password fields after the confirmation email is sent.
     */
    private function resetForm(): void
    {
        $this->currentPassword = '';
        $this->password = '';
        $this->passwordConfirmation = '';
    }
}
