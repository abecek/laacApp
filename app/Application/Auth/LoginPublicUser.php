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
use App\Application\GameBan\ReadAccountGameBan;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\QueryException;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class LoginPublicUser
{
    /**
     * Coordinate public login without exposing auth internals to Livewire or controllers.
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList") Each independent login gate remains injectable.
     */
    public function __construct(
        private readonly Hasher $hasher,
        private readonly PublicAuthConfiguration $authConfig,
        private readonly PublicAuthRateLimiter $rateLimiter,
        private readonly AccountActivityLogger $accountLogger,
        private readonly RequiredAgreementResolver $agreementResolver,
        private readonly CharacterAccessHolds $holds,
        private readonly PublicTwoFactorConfiguration $mfaConfig,
        private readonly PendingPublicTwoFactorChallenge $pendingMfa,
        private readonly CompletePublicUserLogin $completeLogin,
        private readonly ReadAccountGameBan $accountBan,
    ) {}

    /**
     * Authenticate an active account, or a verified owner's strictly restricted ban-inspection session.
     *
     * @throws PublicAuthRateLimitExceededException
     * @throws PublicLoginFailedException
     * @throws PublicLoginAgreementRequiredException
     * @throws PublicLoginPendingVerificationException
     * @throws PublicLoginSuspendedException
     * @throws QueryException If identity, agreements, or private ban ownership cannot be read.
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

        if ($this->requiresAgreements($user)) {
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

    /** Restricted ban inspection does not grant account access or require accepting new agreements. */
    private function requiresAgreements(User $user): bool
    {
        return $user->status !== PublicUserStatus::Banned && $this->agreementResolver->hasMissingForUser($user);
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
        return $user->getRawOriginal('status') === PublicUserStatus::Suspended->value
            || $this->holds->getWebRestriction($user) === 'security_report';
    }

    /**
     * Allow verified active users, or an explicitly restricted session for a verified owned game ban.
     *
     * @throws QueryException If the local ban ownership cannot be verified.
     */
    private function canLogin(User $user): bool
    {
        return $user->email_verified_at !== null
            && ($user->status === PublicUserStatus::Active || $this->accountBan->allowsRestrictedLogin($user));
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
