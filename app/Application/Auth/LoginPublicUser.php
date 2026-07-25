<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\Exceptions\PublicLoginAgreementRequiredException;
use App\Application\Auth\Exceptions\PublicLoginFailedException;
use App\Application\Auth\Exceptions\PublicLoginPendingVerificationException;
use App\Application\Auth\Exceptions\PublicLoginSuspendedException;
use App\Application\Consent\RequiredAgreementResolver;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Hashing\Hasher;
use LogicException;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class LoginPublicUser
{
    public const string SESSION_VERSION_KEY = 'public_auth_session_version';

    /**
     * Coordinate public login without exposing auth internals to Livewire or controllers.
     */
    public function __construct(
        private readonly AuthFactory $authFactory,
        private readonly Hasher $hasher,
        private readonly PublicAuthConfiguration $authConfig,
        private readonly PublicAuthRateLimiter $rateLimiter,
        private readonly RecordPublicUserLoginEvent $loginEvents,
        private readonly AccountActivityLogger $accountLogger,
        private readonly RequiredAgreementResolver $agreementResolver,
    ) {}

    /**
     * Authenticate an active public user and create the session-side login state.
     *
     * @throws PublicAuthRateLimitExceededException
     * @throws PublicLoginFailedException
     * @throws PublicLoginAgreementRequiredException
     * @throws PublicLoginPendingVerificationException
     * @throws PublicLoginSuspendedException
     */
    public function login(string $identifier, string $password, ?string $ipAddress, ?string $userAgent): User
    {
        $this->rateLimiter->ensureLoginIsAllowed($ipAddress, $identifier);

        $user = $this->findUser($identifier);

        if ($user === null || ! $this->hasValidPassword($user, $password)) {
            $this->rejectLogin($ipAddress, $identifier, 'invalid_credentials');
        }

        if ($this->isPendingEmailVerification($user)) {
            $this->rateLimiter->hitFailedLogin($ipAddress, $identifier);
            $this->accountLogger->publicLoginRejected($identifier, 'pending_email_verification', $ipAddress);

            throw new PublicLoginPendingVerificationException;
        }

        if ($this->isSuspended($user)) {
            $this->rateLimiter->hitFailedLogin($ipAddress, $identifier);
            $this->accountLogger->publicLoginRejected($identifier, 'suspended_account', $ipAddress);

            throw new PublicLoginSuspendedException;
        }

        if (! $this->canLogin($user)) {
            $this->rejectLogin($ipAddress, $identifier, 'inactive_account');
        }

        if ($this->agreementResolver->hasMissingForUser($user)) {
            $this->accountLogger->publicLoginRejected($identifier, 'missing_required_agreements', $ipAddress);

            throw new PublicLoginAgreementRequiredException($user);
        }

        $this->webGuard()->login($user);
        session()->put(self::SESSION_VERSION_KEY, (int) $user->auth_session_version);
        $this->rateLimiter->clearFailedLoginAttempts($ipAddress, $identifier);
        $this->loginEvents->record($user, $ipAddress, $userAgent);
        $this->accountLogger->publicLoginSucceeded($user, $ipAddress);

        return $user;
    }

    /**
     * Resolve a public user according to the configured login identifier mode.
     */
    private function findUser(string $identifier): ?User
    {
        $normalizedIdentifier = strtolower(trim($identifier));

        /** @var User|null $user */
        $user = match ($this->authConfig->loginIdentifier()) {
            'nickname' => User::query()->where('nickname', $identifier)->first(),
            'email_or_nickname' => User::query()
                ->where('email', $normalizedIdentifier)
                ->orWhere('nickname', $identifier)
                ->first(),
            default => User::query()->where('email', $normalizedIdentifier)->first(),
        };

        return $user;
    }

    /**
     * Check the submitted password against Laravel's configured password hasher.
     */
    private function hasValidPassword(User $user, string $password): bool
    {
        return $this->hasher->check($password, $user->getAuthPassword());
    }

    /**
     * Identify pending accounts only after credentials are proven valid.
     */
    private function isPendingEmailVerification(User $user): bool
    {
        return $user->getRawOriginal('status') === PublicUserStatus::PendingEmailVerification->value
            || $user->getRawOriginal('email_verified_at') === null;
    }

    /**
     * Identify suspended accounts only after credentials are proven valid.
     */
    private function isSuspended(User $user): bool
    {
        return $user->getRawOriginal('status') === PublicUserStatus::Suspended->value;
    }

    /**
     * Allow only active and verified public users to create sessions.
     */
    private function canLogin(User $user): bool
    {
        return $user->getRawOriginal('status') === PublicUserStatus::Active->value
            && $user->getRawOriginal('email_verified_at') !== null;
    }

    /**
     * Count a rejected login attempt and return the same safe public error.
     *
     * @throws PublicLoginFailedException
     */
    private function rejectLogin(?string $ipAddress, string $identifier, string $reason): never
    {
        $this->rateLimiter->hitFailedLogin($ipAddress, $identifier);
        $this->accountLogger->publicLoginRejected($identifier, $reason, $ipAddress);

        throw new PublicLoginFailedException;
    }

    /**
     * Resolve the public session guard and fail loudly if the guard is misconfigured.
     */
    private function webGuard(): StatefulGuard
    {
        $guard = $this->authFactory->guard('web');

        if (! $guard instanceof StatefulGuard) {
            throw new LogicException('The public web guard must be a stateful session guard.');
        }

        return $guard;
    }
}
