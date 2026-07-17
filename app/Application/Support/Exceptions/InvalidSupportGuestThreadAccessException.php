<?php

declare(strict_types=1);

namespace App\Application\Support\Exceptions;

use RuntimeException;

class InvalidSupportGuestThreadAccessException extends RuntimeException
{
    public const string PUBLIC_MESSAGE = 'This support thread link is invalid or has expired.';

    public function __construct()
    {
        parent::__construct(self::PUBLIC_MESSAGE);
    }
}
