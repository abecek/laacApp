<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\Exceptions\PublicLoginAgreementRequiredException;
use App\Application\Auth\Exceptions\PublicLoginFailedException;
use App\Application\Auth\Exceptions\PublicLoginPendingVerificationException;
use App\Application\Auth\LoginPublicUser;
use App\Application\Auth\PendingLoginAgreementSession;
use App\Application\Auth\PublicAuthConfiguration;
use App\Application\Consent\AcceptRequiredAgreements;
use App\Application\Consent\Data\RequiredAgreementData;
use App\Application\Consent\RequiredAgreementResolver;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class LoginForm extends Component
{
    public string $identifier = '';

    public string $password = '';

    public ?string $errorMessage = null;

    public bool $needsActivation = false;

    public bool $needsAgreements = false;

    public ?string $statusMessage = null;

    /**
     * @var list<int>
     */
    public array $viewedAgreementIds = [];

    /**
     * @var list<int>
     */
    public array $acceptedAgreementIds = [];

    private PendingLoginAgreementSession $pendingSession;

    private RequiredAgreementResolver $agreementResolver;

    /**
     * Resolve agreement services without serializing them into Livewire state.
     */
    public function boot(
        PendingLoginAgreementSession $pendingSession,
        RequiredAgreementResolver $agreementResolver,
    ): void {
        $this->pendingSession = $pendingSession;
        $this->agreementResolver = $agreementResolver;
    }

    /**
     * Render the public login form with labels derived from configured identifier mode.
     */
    public function render(PublicAuthConfiguration $authConfig): View
    {
        $pendingUser = $this->pendingUser();

        return view('livewire.public.auth.login-form', [
            'identifierLabel' => $this->identifierLabel($authConfig->loginIdentifier()),
            'missingRequiredAgreements' => $this->missingRequiredAgreements($pendingUser),
        ]);
    }

    /**
     * Authenticate through the application action and redirect after the session is regenerated.
     */
    public function login(LoginPublicUser $loginPublicUser): void
    {
        $this->errorMessage = null;
        $this->needsActivation = false;
        $this->needsAgreements = false;
        $this->statusMessage = null;
        $this->viewedAgreementIds = [];
        $this->acceptedAgreementIds = [];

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
        } catch (PublicLoginAgreementRequiredException $exception) {
            $this->pendingSession->remember($exception->user());
            $this->needsAgreements = true;
            $this->errorMessage = $exception->getMessage();
            $this->viewedAgreementIds = $this->requiredAgreementIds($exception->user());

            return;
        } catch (
            PublicAuthRateLimitExceededException
            |PublicLoginFailedException $exception
        ) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->redirectRoute('account.dashboard', navigate: true);
    }

    /**
     * Accept the displayed required agreements from the login modal without creating a session.
     */
    public function acceptAgreements(AcceptRequiredAgreements $agreementAccepter): void
    {
        $pendingUser = $this->pendingUser();

        if ($pendingUser === null) {
            $this->resetAgreementModal();
            $this->errorMessage = 'This agreement flow has expired. Please log in again.';

            return;
        }

        $agreementAccepter->acceptMissingForUser(
            $pendingUser,
            $this->viewedAgreementIds,
            $this->acceptedAgreementIds,
            request()->ip(),
            request()->userAgent(),
        );

        $this->pendingSession->forget();
        $this->resetAgreementModal();
        $this->password = '';
        $this->statusMessage = 'Required agreements accepted. Please log in again.';
    }

    /**
     * Close the agreement modal and forget the temporary pre-login agreement state.
     */
    public function closeAgreementModal(): void
    {
        $this->pendingSession->forget();
        $this->resetAgreementModal();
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

    /**
     * Resolve the verified account waiting for agreement acceptance without authenticating it.
     */
    private function pendingUser(): ?User
    {
        return $this->needsAgreements ? $this->pendingSession->user() : null;
    }

    /**
     * Resolve missing required agreement data for the login modal.
     *
     * @return list<RequiredAgreementData>
     */
    private function missingRequiredAgreements(?User $pendingUser): array
    {
        return $pendingUser === null ? [] : $this->agreementResolver->missingForUser($pendingUser);
    }

    /**
     * Build the viewed version list because opening the login modal displays the agreement body immediately.
     *
     * @return list<int>
     */
    private function requiredAgreementIds(User $pendingUser): array
    {
        return array_map(
            static fn (RequiredAgreementData $agreement): int => $agreement->agreementVersionId,
            $this->agreementResolver->missingForUser($pendingUser),
        );
    }

    /**
     * Clear the modal state after acceptance or cancellation.
     */
    private function resetAgreementModal(): void
    {
        $this->needsAgreements = false;
        $this->errorMessage = null;
        $this->viewedAgreementIds = [];
        $this->acceptedAgreementIds = [];
    }
}
