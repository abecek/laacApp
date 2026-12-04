<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Exceptions;

use App\Application\GameAccount\GameAccountOperationsLogger;

/** Operator-facing setup guidance. Only fixed diagnostic messages may be passed to the operations log. */
final class AccountMakerSetupException extends GameAccountOperationException
{
    /** Laravel uses the domain log instead of serializing a registration or database exception trace. */
    public function report(GameAccountOperationsLogger $logger): void
    {
        $logger->setupFailed($this);
    }
}
