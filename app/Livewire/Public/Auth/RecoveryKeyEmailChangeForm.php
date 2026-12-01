<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Account\RequestEmailChangeWithRecoveryKey;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Security\VerifyHumanChallenge;
use App\Domain\Security\HumanChallengePurpose;
use App\Livewire\Concerns\HandlesHumanChallenge;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

class RecoveryKeyEmailChangeForm extends Component
{
    use HandlesHumanChallenge;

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
     * Request new-mailbox confirmation after validating the recovery key.
     */
    public function submit(RequestEmailChangeWithRecoveryKey $changeEmail, VerifyHumanChallenge $challengeVerifier): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->statusMessage = null;
        $this->errorMessage = null;

        if ($this->newEmail !== $this->newEmailConfirmation) {
            $this->addError('newEmailConfirmation', __('The new email confirmation does not match.'));

            return;
        }

        try {
            $this->verifyHumanChallenge($challengeVerifier, HumanChallengePurpose::RecoveryKeyEmailChange);
            $changeEmail->request(
                $this->recoveryKey,
                $this->newEmail,
                request()->ip(),
                request()->userAgent(),
            );
        } catch (PublicAuthRateLimitExceededException $exception) {
            $this->errorMessage = __('Too many attempts. Please try again in :seconds seconds.', [
                'seconds' => $exception->availableInSeconds,
            ]);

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
        $this->statusMessage = 'Confirmation sent. Your current email remains active until the new mailbox confirms.';
    }
}
