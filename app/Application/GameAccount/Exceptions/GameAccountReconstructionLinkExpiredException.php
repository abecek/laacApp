<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Exceptions;

use RuntimeException;

/** @SuppressWarnings("PHPMD.LongClassName") */
final class GameAccountReconstructionLinkExpiredException extends RuntimeException
{
    public function __construct(string $message = 'This reconstruction link has expired.')
    {
        parent::__construct($message);
    }
}
