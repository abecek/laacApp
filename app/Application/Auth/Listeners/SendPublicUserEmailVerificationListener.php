<?php

declare(strict_types=1);

namespace App\Application\Auth\Listeners;

use App\Application\Account\Events\PublicUserRegistered;
use App\Application\Auth\SendPublicUserEmailVerification;
use Throwable;

class SendPublicUserEmailVerificationListener
{
    /**
     * Keep email delivery outside the registration action.
     */
    public function __construct(
        private readonly SendPublicUserEmailVerification $sendVerification,
    ) {}

    /**
     * Send the first activation email after a public user is registered.
     *
     * @throws Throwable
     */
    public function handle(PublicUserRegistered $event): void
    {
        $this->sendVerification->send($event->user);
    }
}
