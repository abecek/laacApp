<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Exceptions;

use App\Domain\GameAccount\GameAccountFailureCategory;
use RuntimeException;
use Throwable;

class GameAccountOperationException extends RuntimeException
{
    public function __construct(
        public readonly GameAccountFailureCategory $failureCategory,
        string $safeMessage,
        ?Throwable $previous = null,
    ) {
        parent::__construct($safeMessage, previous: $previous);
    }
}
