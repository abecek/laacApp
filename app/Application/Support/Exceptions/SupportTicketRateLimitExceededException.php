<?php

declare(strict_types=1);

namespace App\Application\Support\Exceptions;

use RuntimeException;

class SupportTicketRateLimitExceededException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Please wait before creating another support ticket.');
    }
}
