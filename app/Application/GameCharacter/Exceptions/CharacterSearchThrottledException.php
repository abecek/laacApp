<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Exceptions;

use RuntimeException;

final class CharacterSearchThrottledException extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many character searches. Please try again shortly.');
    }
}
