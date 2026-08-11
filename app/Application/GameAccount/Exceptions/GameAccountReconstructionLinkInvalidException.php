<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Exceptions;

use RuntimeException;

/**
 * The reconstruction link cannot be used and no equivalent link exists.
 *
 * Kept separate from the expired case so the page can tell a player whose link simply timed out from one
 * whose link was revoked, replaced, or never valid.
 *
 * @SuppressWarnings("PHPMD.LongClassName")
 */
final class GameAccountReconstructionLinkInvalidException extends RuntimeException
{
    public function __construct(string $message = 'This reconstruction link is no longer valid.')
    {
        parent::__construct($message);
    }
}
