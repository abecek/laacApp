<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Support\Correlation\CorrelationContext;
use Illuminate\Log\LogManager;

/**
 * Record sanitized CSP diagnostics in the existing security operations channel.
 */
final readonly class CspViolationOperationsLogger
{
    public function __construct(
        private LogManager $logs,
        private CorrelationContext $correlationContext,
    ) {}

    /**
     * Write one bounded entry for all valid violations submitted in a browser request.
     *
     * @param  list<array<string, int|string|null>>  $violations
     */
    public function reported(array $violations): void
    {
        if ($violations === []) {
            return;
        }

        $this->logs->channel('security_operations')->warning('Content Security Policy violation reported.', [
            'violations' => $violations,
            'pid' => getmypid() ?: null,
            'correlation_id' => $this->correlationContext->correlationId(),
        ]);
    }
}
