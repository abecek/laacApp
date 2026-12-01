<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\GameAccount\ActivatePendingGameAccountCredentials;
use App\Application\GameAccount\GameAccountActivationRateLimiter;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

final class PendingGameAccountActivationForm extends Component
{
    public string $password = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    /** Render the retry form only while this verified user still owns a provisional credential. */
    public function render(ActivatePendingGameAccountCredentials $activation): View
    {
        return view('livewire.public.account.pending-game-account-activation-form', [
            'activationPending' => $activation->isPending($this->publicUser()),
        ]);
    }

    /** Retry the synchronous game-database write with a freshly submitted current password. */
    public function activate(
        ActivatePendingGameAccountCredentials $activation,
        GameAccountActivationRateLimiter $rateLimiter,
    ): void {
        $this->resetErrorBag();
        $this->statusMessage = null;
        $this->errorMessage = null;
        $validatedInput = $this->validate([
            'password' => ['required', 'string', 'max:255'],
        ], [
            'password.*' => __('Enter your current password.'),
        ]);
        $user = $this->publicUser();

        try {
            $rateLimiter->hitAuthenticatedRetry((int) $user->getKey(), request()->ip());
            $activation->activate($user, (string) $validatedInput['password']);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        } catch (PublicAuthRateLimitExceededException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        } catch (Throwable) {
            $this->errorMessage = 'The game account could not be activated right now. Please try again later.';

            return;
        }

        $this->password = '';
        $this->statusMessage = 'The game account is active and can now be used to sign in to the game.';
    }

    private function publicUser(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
