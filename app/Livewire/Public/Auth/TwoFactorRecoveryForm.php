<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicTwoFactorConfiguration;
use App\Application\Auth\RequestPublicTwoFactorReset;
use App\Application\Security\VerifyHumanChallenge;
use App\Domain\Security\HumanChallengePurpose;
use App\Livewire\Concerns\HandlesHumanChallenge;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

final class TwoFactorRecoveryForm extends Component
{
    use HandlesHumanChallenge;

    public string $recoveryKey = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function render(PublicTwoFactorConfiguration $configuration): View
    {
        return view('livewire.public.auth.two-factor-recovery-form', [
            'resetDelayMinutes' => $configuration->resetDelayMinutes(),
        ]);
    }

    public function submit(
        RequestPublicTwoFactorReset $requestReset,
        VerifyHumanChallenge $challengeVerifier,
    ): void {
        $this->resetErrorBag();
        $this->statusMessage = null;
        $this->errorMessage = null;

        try {
            $this->verifyHumanChallenge($challengeVerifier, HumanChallengePurpose::TwoFactorRecovery);
            $requestReset->request($this->recoveryKey, request()->ip());
        } catch (PublicAuthRateLimitExceededException $exception) {
            $this->errorMessage = __('Too many attempts. Please try again in :seconds seconds.', [
                'seconds' => $exception->availableInSeconds,
            ]);

            return;
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        } catch (Throwable) {
            $this->errorMessage = __('We could not request a two-factor reset right now. Please try again later.');

            return;
        }

        $this->recoveryKey = '';
        $this->statusMessage = __('The reset was requested. Your current factor remains active during the delay. Check your email for the cancellation link.');
    }
}
