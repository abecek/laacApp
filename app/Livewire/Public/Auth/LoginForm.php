<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Auth\CompletePublicUserLogin;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\Exceptions\PublicLoginAgreementRequiredException;
use App\Application\Auth\Exceptions\PublicLoginFailedException;
use App\Application\Auth\Exceptions\PublicLoginPendingVerificationException;
use App\Application\Auth\Exceptions\PublicLoginSuspendedException;
use App\Application\Auth\LoginPublicUser;
use App\Application\Auth\ManagePublicTwoFactorAuthentication;
use App\Application\Auth\PendingLoginAgreementSession;
use App\Application\Auth\PendingPublicTwoFactorChallenge;
use App\Application\Auth\PublicAuthConfiguration;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Auth\PublicTwoFactorAuthenticator;
use App\Application\Auth\PublicTwoFactorConfiguration;
use App\Application\Auth\RotateSessionIdentity;
use App\Application\Consent\AcceptRequiredAgreements;
use App\Application\Consent\Data\RequiredAgreementData;
use App\Application\Consent\RequiredAgreementResolver;
use App\Application\GameAccount\ActivatePendingGameAccountCredentials;
use App\Application\Security\VerifyHumanChallenge;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Security\HumanChallengePurpose;
use App\Livewire\Concerns\HandlesHumanChallenge;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class LoginForm extends Component
{
    use HandlesHumanChallenge;

    public string $identifier = '';

    public string $password = '';

    public ?string $redirectUrl = null;

    public ?string $errorMessage = null;

    public bool $needsActivation = false;

    public bool $needsAgreements = false;

    public ?string $statusMessage = null;

    public bool $needsTwoFactor = false;

    public bool $useRecoveryCode = false;

    public string $twoFactorCode = '';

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

    private ActivatePendingGameAccountCredentials $gameCredentials;

    /**
     * Remember an explicit post-login target supplied by flows that need to resume after authentication.
     */
    public function mount(PendingPublicTwoFactorChallenge $pendingMfa): void
    {
        $redirectUrl = request()->query('redirect');

        if (is_string($redirectUrl)) {
            $this->redirectUrl = $redirectUrl;
        }

        $this->needsTwoFactor = $pendingMfa->user() instanceof User;
    }

    /**
     * Resolve agreement services without serializing them into Livewire state.
     */
    public function boot(
        PendingLoginAgreementSession $pendingSession,
        RequiredAgreementResolver $agreementResolver,
        ActivatePendingGameAccountCredentials $gameCredentials,
    ): void {
        $this->pendingSession = $pendingSession;
        $this->agreementResolver = $agreementResolver;
        $this->gameCredentials = $gameCredentials;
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
    public function login(
        LoginPublicUser $loginPublicUser,
        VerifyHumanChallenge $challengeVerifier,
        RotateSessionIdentity $sessionRotator,
    ): void {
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

        $this->verifyHumanChallenge($challengeVerifier, HumanChallengePurpose::Login);

        try {
            $result = $loginPublicUser->login(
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
            PublicAuthRateLimitExceededException|
            PublicLoginFailedException|
            PublicLoginSuspendedException $exception
        ) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        if ($result->requiresTwoFactor) {
            if (request()->hasSession()) {
                $sessionRotator->afterIdentityChange(request()->session(), 'web');
            }

            $this->needsTwoFactor = true;
            $this->password = '';

            return;
        }

        if (request()->hasSession()) {
            $sessionRotator->afterIdentityChange(request()->session(), 'web');
        }

        $this->redirect($this->postLoginRedirectUrl($result->user), navigate: true);
    }

    public function verifyTwoFactor(
        PendingPublicTwoFactorChallenge $pendingChallenge,
        PublicTwoFactorConfiguration $configuration,
        PublicTwoFactorAuthenticator $authenticator,
        PublicAuthRateLimiter $rateLimiter,
        ManagePublicTwoFactorAuthentication $manager,
        CompletePublicUserLogin $completeLogin,
        RotateSessionIdentity $sessionRotator,
    ): void {
        $this->resetErrorBag();
        $this->errorMessage = null;

        $user = $configuration->enabled() ? $pendingChallenge->user() : null;
        $identifier = $pendingChallenge->identifier();

        if (! $user instanceof User || ! is_string($identifier)) {
            $pendingChallenge->forget();
            $this->resetTwoFactorChallenge();
            $this->errorMessage = __('This two-factor challenge has expired. Enter your password again.');

            return;
        }

        try {
            $rateLimiter->hitTwoFactorChallenge((int) $user->getKey(), request()->ip());
        } catch (PublicAuthRateLimitExceededException $exception) {
            $this->errorMessage = __('Too many attempts. Please try again in :seconds seconds.', [
                'seconds' => $exception->availableInSeconds,
            ]);

            return;
        }

        $isValid = $this->useRecoveryCode
            ? $authenticator->verifyRecoveryCode($user, $this->twoFactorCode)
            : $authenticator->verifyCode($user, trim($this->twoFactorCode));

        if (! $isValid) {
            $this->addError('twoFactorCode', __('The provided authentication code is invalid.'));

            return;
        }

        if ($this->useRecoveryCode) {
            $manager->recordRecoveryCodeUsed($user);
        }

        $completeLogin->complete($user->refresh(), $identifier, request()->ip(), request()->userAgent());
        $pendingChallenge->forget();

        if (request()->hasSession()) {
            $sessionRotator->afterIdentityChange(request()->session(), 'web');
        }

        $this->redirect($this->postLoginRedirectUrl($user), navigate: true);
    }

    public function cancelTwoFactor(PendingPublicTwoFactorChallenge $pendingChallenge): void
    {
        $pendingChallenge->forget();
        $this->resetTwoFactorChallenge();
    }

    public function toggleTwoFactorMethod(): void
    {
        $this->useRecoveryCode = ! $this->useRecoveryCode;
        $this->twoFactorCode = '';
        $this->resetErrorBag('twoFactorCode');
    }

    private function resetTwoFactorChallenge(): void
    {
        $this->needsTwoFactor = false;
        $this->useRecoveryCode = false;
        $this->twoFactorCode = '';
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

    private function postLoginRedirectUrl(User $user): string
    {
        if ($user->status === PublicUserStatus::Banned) {
            $this->clearPostLoginRedirectState();

            return public_route('account.dashboard');
        }
        $redirectUrl = $this->gameCredentials->isPending($user)
            ? public_route('account.security')
            : $this->safeRedirectUrl($this->redirectUrl) ?? public_route('account.dashboard');

        $this->clearPostLoginRedirectState();

        return $redirectUrl;
    }

    private function safeRedirectUrl(mixed $url): ?string
    {
        if (! is_string($url) || trim($url) === '' || str_starts_with($url, '//')) {
            return null;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);

        if ($this->isBlockedRedirectPath($path)) {
            return null;
        }

        if (str_starts_with($url, '/')) {
            return $url;
        }

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $applicationHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $applicationScheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);

        if (
            parse_url($url, PHP_URL_HOST) !== $applicationHost ||
            parse_url($url, PHP_URL_SCHEME) !== $applicationScheme
        ) {
            return null;
        }

        return $url;
    }

    private function isBlockedRedirectPath(string $path): bool
    {
        return in_array($path, [
            parse_url(public_route_path('login.show'), PHP_URL_PATH),
            parse_url(public_route_path('register.show'), PHP_URL_PATH),
            parse_url(public_route_path('logout'), PHP_URL_PATH),
        ], true);
    }

    private function clearPostLoginRedirectState(): void
    {
        $this->redirectUrl = null;

        if (request()->hasSession()) {
            request()->session()->forget('url.intended');
        }

        session()->forget('url.intended');
    }
}
