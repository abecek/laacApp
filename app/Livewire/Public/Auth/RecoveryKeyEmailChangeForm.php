<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Account\ChangeEmailWithRecoveryKey;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

class RecoveryKeyEmailChangeForm extends Component
{
    public string $recoveryKey = '';

    public string $newEmail = '';

    public string $newEmailConfirmation = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function render(): View
    {
        return view('livewire.public.auth.recovery-key-email-change-form');
    }

    /**
     * Change the account email after validating the recovery key.
     */
    public function submit(ChangeEmailWithRecoveryKey $changeEmail): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->statusMessage = null;
        $this->errorMessage = null;

        if ($this->newEmail !== $this->newEmailConfirmation) {
            $this->addError('newEmailConfirmation', 'The new email confirmation does not match.');

            return;
        }

        try {
            $changeEmail->change(
                $this->recoveryKey,
                $this->newEmail,
                request()->ip(),
                request()->userAgent(),
            );
        } catch (PublicAuthRateLimitExceededException $exception) {
            $this->errorMessage = 'Too many attempts. Please try again in '.$exception->availableInSeconds.' seconds.';

            return;
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        } catch (Throwable) {
            $this->errorMessage = 'We could not change the email address right now. Please try again later.';

            return;
        }

        $this->recoveryKey = '';
        $this->newEmail = '';
        $this->newEmailConfirmation = '';
        $this->statusMessage = 'Email address changed. Check the new mailbox for a verification link.';
    }
}
