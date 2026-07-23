<?php

declare(strict_types=1);

namespace App\Application\Security\Exceptions;

use RuntimeException;

final class HumanChallengeRejectedException extends RuntimeException
{
    /**
     * @param  list<string>  $errorCodes
     */
    public function __construct(
        public readonly array $errorCodes = [],
        public readonly ?string $responseAction = null,
        public readonly ?string $responseHostname = null,
    ) {
        parent::__construct('Human challenge verification was rejected.');
    }
}
