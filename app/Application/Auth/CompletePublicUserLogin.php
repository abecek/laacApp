<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use LogicException;

final readonly class CompletePublicUserLogin
{
    public function __construct(
        private AuthFactory $authFactory,
        private PublicAuthRateLimiter $rateLimiter,
        private RecordPublicUserLoginEvent $loginEvents,
        private AccountActivityLogger $accountLogger,
    ) {}

    public function complete(
        User $user,
        string $identifier,
        ?string $ipAddress,
        ?string $userAgent,
    ): void {
        $guard = $this->authFactory->guard('web');

        if (! $guard instanceof StatefulGuard) {
            throw new LogicException('The public web guard must be a stateful session guard.');
        }

        $guard->login($user);
        session()->put(AuthSessionVersion::PUBLIC_SESSION_KEY, (int) $user->auth_session_version);
        $this->rateLimiter->clearFailedLoginAttempts($ipAddress, $identifier);
        $this->rateLimiter->clearTwoFactorChallengeAttempts((int) $user->getKey(), $ipAddress);
        $this->loginEvents->record($user, $ipAddress, $userAgent);
        $this->accountLogger->publicLoginSucceeded($user, $ipAddress);
    }
}
