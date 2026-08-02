<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Data\PublicLoginResult;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\Exceptions\PublicLoginAgreementRequiredException;
use App\Application\Auth\Exceptions\PublicLoginFailedException;
use App\Application\Auth\Exceptions\PublicLoginPendingVerificationException;
use App\Application\Auth\Exceptions\PublicLoginSuspendedException;
use App\Application\Consent\RequiredAgreementResolver;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class LoginPublicUser
{
    /**
     * Coordinate public login without exposing auth internals to Livewire or controllers.
     */
    public function __construct(
        private readonly Hasher $hasher,
        private readonly PublicAuthConfiguration $authConfig,
        private readonly PublicAuthRateLimiter $rateLimiter,
        private readonly AccountActivityLogger $accountLogger,
        private readonly RequiredAgreementResolver $agreementResolver,
        private readonly PublicTwoFactorConfiguration $mfaConfig,
        private readonly PendingPublicTwoFactorChallenge $pendingMfa,
        private readonly CompletePublicUserLogin $completeLogin,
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
    public function login(
        string $identifier,
        string $password,
        ?string $ipAddress,
        ?string $userAgent,
    ): PublicLoginResult {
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

        if ($this->mfaConfig->enabled() && $user->hasPublicTwoFactorAuthentication()) {
            $this->pendingMfa->begin($user, $identifier);

            return new PublicLoginResult($user, requiresTwoFactor: true);
        }

        $this->completeLogin->complete($user, $identifier, $ipAddress, $userAgent);

        return new PublicLoginResult($user, requiresTwoFactor: false);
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
}
