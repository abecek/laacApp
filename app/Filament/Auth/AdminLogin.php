<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use App\Application\Admin\AdminActivityLogger;
use App\Application\Auth\AuthSessionVersion;
use App\Application\Auth\EndGuardSession;
use App\Application\Auth\RotateSessionIdentity;
use App\Application\Security\VerifyHumanChallenge;
use App\Domain\Auth\AdminUserStatus;
use App\Domain\Security\HumanChallengePurpose;
use App\Livewire\Concerns\HandlesHumanChallenge;
use App\Models\AdminUser;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class AdminLogin extends Login
{
    use HandlesHumanChallenge;

    /**
     * @var array{status: 'danger'|'success', message: string}|null
     */
    public ?array $activationFeedback = null;

    private VerifyHumanChallenge $challengeVerifier;

    public function boot(VerifyHumanChallenge $challengeVerifier): void
    {
        $this->challengeVerifier = $challengeVerifier;
    }

    public function mount(): void
    {
        $authGuard = $this->authGuard();
        $session = request()->hasSession() ? request()->session() : null;

        if ($authGuard->check()) {
            $user = $authGuard->user();

            if ($user instanceof FilamentUser && $user->canAccessPanel($this->currentPanel())) {
                redirect()->to($this->postLoginUrl());

                return;
            }

            $this->clearSession($session);
        }

        $this->form->fill();
        $this->pullActivationFeedbackFromSession($session);
        $this->pullStatusFeedbackFromSession($session);
    }

    /**
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function form(Schema $schema): Schema
    {
        $schema = parent::form($schema);

        return $schema
            ->components([
                ...$schema->getComponents(),
                View::make('filament.theme.admin.auth.human-challenge'),
            ]);
    }

    /**
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE),
                View::make('filament.theme.admin.auth.login-feedback')
                    ->viewData([
                        'activationFeedback' => $this->activationFeedback,
                    ])
                    ->visible(fn (): bool => $this->activationFeedback !== null),
                $this->getFormContentComponent(),
                $this->getMultiFactorChallengeFormContentComponent(),
                RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER),
            ]);
    }

    /**
     * Authenticate admins while surfacing a specific message for pending activation identities.
     *
     * @throws Throwable
     */
    public function authenticate(): ?LoginResponse
    {
        $data = $this->form->getState();

        if (! $this->isSubmittingMultiFactorChallenge()) {
            $this->verifyHumanChallenge($this->challengeVerifier, HumanChallengePurpose::AdminLogin);
        }

        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $credentials = $this->getCredentialsFromFormData($data);
        $remember = $data['remember'] ?? false;
        $timeboxDuration = (int) config('auth.timebox_duration', 200_000);
        $authGuard = $this->authGuard();
        $user = $this->resolveAuthenticatedUser($authGuard, $credentials, $remember, $timeboxDuration);

        $this->rejectPendingActivationUser($user, $authGuard, $credentials);

        $multiFactorRequired = $this->beginMultiFactorChallengeIfNeeded($user, $timeboxDuration);

        if ($multiFactorRequired) {
            return null;
        }

        $this->attemptPanelLogin($authGuard, $credentials, $remember, $user);

        app(RotateSessionIdentity::class)->afterIdentityChange(app(Session::class), 'admin');

        if ($user instanceof AdminUser) {
            session()->put(AuthSessionVersion::ADMIN_SESSION_KEY, (int) $user->auth_session_version);
        }

        return app(AdminLoginResponse::class);
    }

    /**
     * Show a dedicated message when the credentials are correct but the admin must activate via email first.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function throwPendingActivationValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.email' => 'This admin account is not activated yet. Please check your email.',
        ]);
    }

    /**
     * Resolve a real admin identity by credentials before panel-level authorization checks run.
     *
     * @param  array<string, mixed>  $credentials
     *
     * @throws Throwable
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function resolveAuthenticatedUser(
        SessionGuard $authGuard,
        array $credentials,
        bool $remember,
        int $timeboxDuration,
    ): Authenticatable {
        $authProvider = $authGuard->getProvider();

        return app(Timebox::class)->call(function (Timebox $timebox) use (
            $authProvider,
            $authGuard,
            $credentials,
            $remember,
        ): Authenticatable {
            $this->fireAttemptingEvent($authGuard, $credentials, $remember);

            $user = $authProvider->retrieveByCredentials($credentials);

            if ((! $user) || (! $authProvider->validateCredentials($user, $credentials))) {
                $this->userUndertakingMultiFactorAuthentication = null;

                $this->fireFailedEvent($authGuard, $user, $credentials);
                $this->throwFailureValidationException();
            }

            $timebox->returnEarly();

            return $user;
        }, $timeboxDuration);
    }

    /**
     * Stop invited admins before generic Filament login failure hides the activation requirement.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function rejectPendingActivationUser(
        Authenticatable $user,
        SessionGuard $authGuard,
        array $credentials,
    ): void {
        if (! $this->isPendingActivationUser($user)) {
            return;
        }

        assert($user instanceof AdminUser);

        $this->userUndertakingMultiFactorAuthentication = null;
        $this->fireFailedEvent($authGuard, $user, $credentials);
        app(AdminActivityLogger::class)->adminAccessDenied($user, 'pending_activation_login', $this->panelId());
        $this->throwPendingActivationValidationException();
    }

    /**
     * Run Filament's multi-factor bootstrap while keeping the admin-specific login message override.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function beginMultiFactorChallengeIfNeeded(Authenticatable $user, int $timeboxDuration): bool
    {
        return app(Timebox::class)->call(function () use ($user): bool {
            $challengeUser = $this->getUserUndertakingMultiFactorAuthentication();
            if ($challengeUser && $this->isSubmittingMultiFactorChallenge()
                && hash_equals(Filament::getUserScopedAuthIdentifier($challengeUser), Filament::getUserScopedAuthIdentifier($user))) {
                if ($this->isMultiFactorChallengeRateLimited($user)) {
                    return true;
                }

                $this->cacheSchema('multiFactorChallengeForm', null);
                $this->multiFactorChallengeForm->validate();

                return false;
            }

            $this->userUndertakingMultiFactorAuthentication = null;
            $challenge = $this->getMultiFactorChallenge();
            $provider = $challenge->getFirstEnabledProvider($user);
            if ($provider !== null) {
                $this->userUndertakingMultiFactorAuthentication = encrypt([
                    'identifier' => $user->getAuthIdentifier(),
                    'userKey' => Filament::getUserScopedAuthIdentifier($user),
                    'passwordKey' => $this->getUserUndertakingMultiFactorAuthenticationPasswordKey($user),
                    'loginDataHash' => $this->getMultiFactorChallengeLoginDataHash(),
                ]);
                $challenge->beforeChallenge($user, $provider);
            }

            if (filled($this->userUndertakingMultiFactorAuthentication)) {
                $this->cacheSchema('multiFactorChallengeForm', null);
                $this->multiFactorChallengeForm->fill();

                return true;
            }

            return false;
        }, $timeboxDuration);
    }

    /**
     * Let Filament finish the guarded login only for admins who can access the current panel.
     *
     * @param  array<string, mixed>  $credentials
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function attemptPanelLogin(
        SessionGuard $authGuard,
        array $credentials,
        bool $remember,
        Authenticatable $user,
    ): void {
        $challengePasswordKey = $this->getUserUndertakingMultiFactorAuthenticationData()['passwordKey'] ?? null;
        if (! $authGuard->attemptWhen($credentials, function (Authenticatable $candidate) use ($user, $challengePasswordKey): bool {
            if (! hash_equals(Filament::getUserScopedAuthIdentifier($user), Filament::getUserScopedAuthIdentifier($candidate))
                || ($challengePasswordKey !== null && ! hash_equals($challengePasswordKey, $this->getUserUndertakingMultiFactorAuthenticationPasswordKey($candidate)))) {
                return false;
            }

            if (! ($candidate instanceof FilamentUser)) {
                return true;
            }

            return $candidate->canAccessPanel($this->currentPanel());
        }, $remember)) {
            $this->fireFailedEvent($authGuard, $user, $credentials);
            $this->throwFailureValidationException();
        }
    }

    /**
     * Detect the invited admin state before Filament falls back to its generic credential failure.
     */
    private function isPendingActivationUser(Authenticatable $user): bool
    {
        return $user instanceof AdminUser
            && $user->getRawOriginal('status') === AdminUserStatus::PendingActivation->value;
    }

    /**
     * Keep admin access-denied logs aligned with the configured panel identifier.
     */
    private function panelId(): ?string
    {
        return $this->currentPanel()?->getId();
    }

    /**
     * Surface activation-link feedback on first paint because redirected Filament login pages do not replay field errors.
     */
    private function pullActivationFeedbackFromSession(?object $session): void
    {
        if ($session === null) {
            return;
        }

        $message = $session->pull('adminActivationError');

        if (! is_string($message) || $message === '') {
            return;
        }

        $this->activationFeedback = [
            'status' => 'danger',
            'message' => $message,
        ];
    }

    /**
     * Surface redirect-based success states in the same dedicated box as activation failures.
     */
    private function pullStatusFeedbackFromSession(?object $session): void
    {
        if ($session === null || $this->activationFeedback !== null) {
            return;
        }

        $message = $session->pull('status');

        if (! is_string($message) || $message === '') {
            return;
        }

        $this->activationFeedback = [
            'status' => 'success',
            'message' => $message,
        ];
    }

    /**
     * Remove an authenticated admin who still cannot use the panel, without touching a public login.
     *
     * The panel shares one session cookie with the public site, so this ends only the `admin` guard instead of
     * flushing the whole session.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function clearSession(?object $session): void
    {
        if (! $session instanceof Session) {
            return;
        }

        app(EndGuardSession::class)->end('admin', $session);
    }

    /**
     * Resolve the active admin panel without scattering facade access through the main flow.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function currentPanel(): ?Panel
    {
        return Filament::getCurrentOrDefaultPanel();
    }

    /**
     * Resolve the configured admin guard once per login attempt.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function authGuard(): SessionGuard
    {
        /** @var SessionGuard $authGuard */
        $authGuard = Filament::auth();

        return $authGuard;
    }

    /**
     * Resolve the first reachable post-login destination for this admin panel.
     */
    private function postLoginUrl(): string
    {
        return $this->currentPanel()?->getRedirectUrl()
            ?? $this->currentPanel()?->getUrl()
            ?? url('/');
    }
}
