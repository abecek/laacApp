<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\Auth\CancelPublicUserEmailChange;
use App\Application\Auth\Exceptions\CurrentPasswordInvalidException;
use App\Application\Auth\Exceptions\EmailChangeTokenInvalidException;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicAuthConfiguration;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Auth\RequestPublicUserEmailChange;
use App\Application\Security\VerifyHumanChallenge;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Domain\Security\HumanChallengePurpose;
use App\Livewire\Concerns\HandlesHumanChallenge;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class EmailChangeForm extends Component
{
    use HandlesHumanChallenge;

    public string $newEmail = '';

    public string $newEmailConfirmation = '';

    public string $currentPassword = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    /**
     * Render feature availability, cooldown, and the current pending request.
     */
    public function render(PublicAuthConfiguration $authConfig): View
    {
        $user = $this->publicUser();

        return view('livewire.public.account.email-change-form', [
            'emailChangeEnabled' => $authConfig->emailChangeEnabled(),
            'currentEmail' => $user->email,
            'pendingEmailChange' => $this->pendingRequest($user),
            'changeAvailableAt' => $this->changeAvailableAt($user, $authConfig),
        ]);
    }

    /**
     * Validate credentials and create a pending request without changing the current email.
     */
    public function requestChange(
        PublicAuthRateLimiter $rateLimiter,
        RequestPublicUserEmailChange $emailChange,
        VerifyHumanChallenge $challengeVerifier,
        AuthFactory $authFactory,
    ): void {
        $this->resetFeedback();

        $validatedInput = $this->validate([
            'newEmail' => ['required', 'string', 'email:rfc', 'max:255'],
            'newEmailConfirmation' => ['required', 'same:newEmail'],
            'currentPassword' => ['required', 'string', 'max:255'],
        ]);
        $user = $this->publicUser();

        try {
            $rateLimiter->hitEmailChangeRequest((int) $user->getKey(), request()->ip());
            $this->verifyHumanChallenge($challengeVerifier, HumanChallengePurpose::EmailChangeRequest);
            $emailChange->request(
                $user,
                (string) $validatedInput['currentPassword'],
                (string) $validatedInput['newEmail'],
                request()->ip(),
                request()->userAgent(),
            );
            $guard = $authFactory->guard('web');

            if ($guard instanceof SessionGuard) {
                $guard->logoutOtherDevices((string) $validatedInput['currentPassword']);
            }
        } catch (
            PublicAuthRateLimitExceededException|CurrentPasswordInvalidException|ValidationException $exception
        ) {
            if ($exception instanceof ValidationException) {
                $this->setErrorBag($exception->validator->errors());

                return;
            }

            $this->errorMessage = $exception->getMessage();

            return;
        } catch (Throwable) {
            $this->errorMessage = 'We could not request the email change right now. Please try again later.';

            return;
        }

        $this->resetForm();
        $this->statusMessage = 'Confirmation links were sent. Your current email remains active until the new mailbox confirms.';
    }

    /**
     * Cancel the current user's own pending request from the authenticated security page.
     */
    public function cancelPending(
        int $requestId,
        CancelPublicUserEmailChange $cancelEmailChange,
    ): void {
        $this->resetFeedback();
        /** @var UserEmailChangeRequest|null $changeRequest */
        $changeRequest = UserEmailChangeRequest::query()->find($requestId);

        if ($changeRequest === null) {
            $this->errorMessage = 'The pending email change was not found.';

            return;
        }

        try {
            $cancelEmailChange->cancelForUser($this->publicUser(), $changeRequest);
        } catch (EmailChangeTokenInvalidException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        }

        $this->statusMessage = 'The pending email change was cancelled.';
    }

    private function pendingRequest(User $user): ?UserEmailChangeRequest
    {
        return UserEmailChangeRequest::query()
            ->where('user_id', $user->getKey())
            ->where('status', EmailChangeRequestStatus::Pending)
            ->where('expires_at', '>', now())
            ->latest('requested_at')
            ->first();
    }

    private function changeAvailableAt(User $user, PublicAuthConfiguration $authConfig): ?Carbon
    {
        $cooldownDays = $authConfig->emailChangeCooldownDays();

        if ($cooldownDays <= 0) {
            return null;
        }

        /** @var UserEmailChangeRequest|null $lastChange */
        $lastChange = UserEmailChangeRequest::query()
            ->where('user_id', $user->getKey())
            ->where('status', EmailChangeRequestStatus::Confirmed)
            ->latest('confirmed_at')
            ->first();
        $confirmedAt = $lastChange?->confirmed_at;

        if (! $confirmedAt instanceof Carbon) {
            return null;
        }

        $availableAt = $confirmedAt->copy()->addDays($cooldownDays);

        return now()->lessThan($availableAt) ? $availableAt : null;
    }

    private function publicUser(): User
    {
        $user = request()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function resetForm(): void
    {
        $this->newEmail = '';
        $this->newEmailConfirmation = '';
        $this->currentPassword = '';
    }

    private function resetFeedback(): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
        $this->resetErrorBag();
    }
}
