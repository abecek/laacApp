<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class CurrentPasswordInvalidException extends RuntimeException
{
    protected $message = 'The current password is invalid.';
}
