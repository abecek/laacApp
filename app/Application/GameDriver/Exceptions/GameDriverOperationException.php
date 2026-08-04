<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Exceptions;

use App\Domain\GameDriver\GameDriverFailureCategory;
use RuntimeException;
use Throwable;

class GameDriverOperationException extends RuntimeException
{
    public function __construct(
        public readonly GameDriverFailureCategory $failureCategory,
        string $safeMessage,
        ?Throwable $previous = null,
    ) {
        parent::__construct($safeMessage, previous: $previous);
    }
}
