<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\Exceptions\PublicLoginFailedException;
use App\Application\Auth\Exceptions\PublicLoginPendingVerificationException;
use App\Application\Auth\LoginPublicUser;
use App\Application\Auth\PublicAuthConfiguration;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class LoginForm extends Component
{
    public string $identifier = '';

    public string $password = '';

    public ?string $errorMessage = null;

    public bool $needsActivation = false;

    /**
     * Render the public login form with labels derived from configured identifier mode.
     */
    public function render(PublicAuthConfiguration $authConfig): View
    {
        return view('livewire.public.auth.login-form', [
            'identifierLabel' => $this->identifierLabel($authConfig->loginIdentifier()),
        ]);
    }

    /**
     * Authenticate through the application action and redirect after the session is regenerated.
     */
    public function login(LoginPublicUser $loginPublicUser): void
    {
        $this->errorMessage = null;
        $this->needsActivation = false;

        $validatedInput = $this->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        try {
            $loginPublicUser->login(
                (string) $validatedInput['identifier'],
                (string) $validatedInput['password'],
                request()->ip(),
                request()->userAgent(),
            );
        } catch (PublicLoginPendingVerificationException $exception) {
            $this->needsActivation = true;
            $this->errorMessage = $exception->getMessage();

            return;
        } catch (PublicAuthRateLimitExceededException|PublicLoginFailedException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->redirectRoute('home', navigate: true);
    }

    /**
     * Match the login input label to the configured public identifier policy.
     */
    private function identifierLabel(string $loginIdentifier): string
    {
        return match ($loginIdentifier) {
            'nickname' => 'Nickname',
            'email_or_nickname' => 'Email or nickname',
            default => 'Email',
        };
    }
}
