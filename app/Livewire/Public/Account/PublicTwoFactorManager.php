<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\ManagePublicTwoFactorAuthentication;
use App\Application\Auth\PendingPublicTwoFactorEnrollment;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Auth\PublicTwoFactorAuthenticator;
use App\Application\Auth\PublicTwoFactorConfiguration;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** @SuppressWarnings("PHPMD.LongVariable") */
final class PublicTwoFactorManager extends Component
{
    public string $password = '';

    public string $setupCode = '';

    public string $proofCode = '';

    public bool $useRecoveryCode = false;

    public bool $setupActive = false;

    /** @var list<string> */
    public array $generatedRecoveryCodes = [];

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function mount(PendingPublicTwoFactorEnrollment $pendingEnrollment): void
    {
        $this->setupActive = $pendingEnrollment->secretFor((int) $this->publicUser()->getKey()) !== null;
    }

    public function render(
        PublicTwoFactorConfiguration $configuration,
        PendingPublicTwoFactorEnrollment $pendingEnrollment,
        PublicTwoFactorAuthenticator $authenticator,
    ): View {
        $user = $this->publicUser();
        $secret = $this->setupActive
            ? $pendingEnrollment->secretFor((int) $user->getKey())
            : null;

        return view('livewire.public.account.public-two-factor-manager', [
            'featureEnabled' => $configuration->enabled(),
            'required' => $configuration->required(),
            'isEnabled' => $user->hasPublicTwoFactorAuthentication(),
            'setupSecret' => $secret,
            'qrCodeDataUri' => is_string($secret) ? $authenticator->qrCodeDataUri($secret, $user) : null,
        ]);
    }

    public function beginSetup(
        Hasher $hasher,
        PublicTwoFactorConfiguration $configuration,
        PublicTwoFactorAuthenticator $authenticator,
        PendingPublicTwoFactorEnrollment $pendingEnrollment,
    ): void {
        $this->resetFeedback();
        $user = $this->publicUser();

        if (! $configuration->enabled()) {
            $this->errorMessage = __('Two-factor authentication is currently disabled.');

            return;
        }

        if (! $hasher->check($this->password, $user->getAuthPassword())) {
            $this->addError('password', __('The provided password is incorrect.'));

            return;
        }

        $pendingEnrollment->store((int) $user->getKey(), $authenticator->generateSecret());
        $this->password = '';
        $this->setupActive = true;
    }

    public function confirmSetup(
        PendingPublicTwoFactorEnrollment $pendingEnrollment,
        PublicTwoFactorAuthenticator $authenticator,
        ManagePublicTwoFactorAuthentication $manager,
    ): void {
        $this->resetFeedback();
        $user = $this->publicUser();
        $secret = $pendingEnrollment->secretFor((int) $user->getKey());

        if (! is_string($secret)) {
            $this->setupActive = false;
            $this->errorMessage = __('This two-factor setup has expired. Start again.');

            return;
        }

        if (! $authenticator->verifyEnrollmentCode($secret, trim($this->setupCode))) {
            $this->addError('setupCode', __('The provided authentication code is invalid.'));

            return;
        }

        $codes = $authenticator->generateRecoveryCodes();
        $manager->enable($user, $secret, $codes);
        $pendingEnrollment->forget();
        $this->setupCode = '';
        $this->setupActive = false;
        $this->generatedRecoveryCodes = $codes;
        $this->statusMessage = __('Two-factor authentication is enabled. Store the recovery codes now.');
    }

    public function cancelSetup(PendingPublicTwoFactorEnrollment $pendingEnrollment): void
    {
        $pendingEnrollment->forget();
        $this->setupActive = false;
        $this->setupCode = '';
        $this->resetFeedback();
    }

    public function regenerateRecoveryCodes(
        Hasher $hasher,
        PublicTwoFactorAuthenticator $authenticator,
        PublicAuthRateLimiter $rateLimiter,
        ManagePublicTwoFactorAuthentication $manager,
    ): void {
        $this->resetFeedback();
        $user = $this->publicUser();

        if (! $this->verifyManagementProof($user, $hasher, $authenticator, $rateLimiter, $manager)) {
            return;
        }

        $this->generatedRecoveryCodes = $manager->regenerateRecoveryCodes($user->refresh());
        $this->clearProof();
        $this->statusMessage = __('New recovery codes were generated. Store them now.');
    }

    public function disable(
        Hasher $hasher,
        PublicTwoFactorConfiguration $configuration,
        PublicTwoFactorAuthenticator $authenticator,
        PublicAuthRateLimiter $rateLimiter,
        ManagePublicTwoFactorAuthentication $manager,
    ): void {
        $this->resetFeedback();

        if ($configuration->required()) {
            $this->errorMessage = __('Two-factor authentication is required and cannot be disabled.');

            return;
        }

        $user = $this->publicUser();

        if (! $this->verifyManagementProof($user, $hasher, $authenticator, $rateLimiter, $manager)) {
            return;
        }

        $manager->disableSelfService($user->refresh());
        $this->clearProof();
        $this->statusMessage = __('Two-factor authentication was disabled.');
    }

    private function verifyManagementProof(
        User $user,
        Hasher $hasher,
        PublicTwoFactorAuthenticator $authenticator,
        PublicAuthRateLimiter $rateLimiter,
        ManagePublicTwoFactorAuthentication $manager,
    ): bool {
        if (! $hasher->check($this->password, $user->getAuthPassword())) {
            $this->addError('password', __('The provided password is incorrect.'));

            return false;
        }

        try {
            $rateLimiter->hitTwoFactorChallenge((int) $user->getKey(), request()->ip());
        } catch (PublicAuthRateLimitExceededException $exception) {
            $this->errorMessage = __('Too many attempts. Please try again in :seconds seconds.', [
                'seconds' => $exception->availableInSeconds,
            ]);

            return false;
        }

        $verified = $this->useRecoveryCode
            ? $authenticator->verifyRecoveryCode($user, $this->proofCode)
            : $authenticator->verifyCode($user, trim($this->proofCode));

        if (! $verified) {
            $this->addError('proofCode', __('The provided authentication code is invalid.'));

            return false;
        }

        if ($this->useRecoveryCode) {
            $manager->recordRecoveryCodeUsed($user);
        }

        $rateLimiter->clearTwoFactorChallengeAttempts((int) $user->getKey(), request()->ip());

        return true;
    }

    private function publicUser(): User
    {
        $user = auth('web')->user();
        assert($user instanceof User);

        return $user;
    }

    private function resetFeedback(): void
    {
        $this->resetErrorBag();
        $this->errorMessage = null;
        $this->statusMessage = null;
        $this->generatedRecoveryCodes = [];
    }

    private function clearProof(): void
    {
        $this->password = '';
        $this->proofCode = '';
        $this->useRecoveryCode = false;
    }
}
