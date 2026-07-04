<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use App\Models\User;
use RuntimeException;

class PublicLoginAgreementRequiredException extends RuntimeException
{
    /**
     * Explain that updated required agreements must be accepted before a session can be created.
     */
    public function __construct(
        private readonly User $user,
    ) {
        parent::__construct('Your account must accept updated required agreements before login.');
    }

    /**
     * Expose the verified account so the UI can start a pre-login agreement flow without logging in.
     */
    public function user(): User
    {
        return $this->user;
    }
}
