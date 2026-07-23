<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Security\HumanChallengePurpose;
use App\Support\Correlation\CorrelationContext;
use Illuminate\Log\LogManager;
use Throwable;

final class HumanChallengeOperationsLogger
{
    public function __construct(
        private readonly LogManager $logs,
        private readonly CorrelationContext $correlationContext,
    ) {}

    /**
     * @param  list<string>  $errorCodes
     */
    public function rejected(
        HumanChallengePurpose $purpose,
        array $errorCodes,
        ?string $action,
        ?string $hostname,
    ): void {
        $this->logs->channel('security_operations')->warning('Human challenge rejected.', [
            'purpose' => $purpose->value,
            'error_codes' => $errorCodes,
            'response_action' => $action,
            'response_hostname' => $hostname,
            'correlation_id' => $this->correlationContext->correlationId(),
        ]);
    }

    public function unavailable(HumanChallengePurpose $purpose, Throwable $exception): void
    {
        $this->logs->channel('security_operations')->error('Human challenge provider unavailable.', [
            'purpose' => $purpose->value,
            'exception' => $exception::class,
            'correlation_id' => $this->correlationContext->correlationId(),
        ]);
    }
}
