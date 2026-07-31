<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Support\Correlation\CorrelationContext;
use Illuminate\Log\LogManager;

/**
 * Report recovery-key lookup integrity failures without logging credential material or database hashes.
 */
final readonly class RecoveryKeyLookupOperationsLogger
{
    public function __construct(
        private LogManager $logs,
        private CorrelationContext $correlationContext,
    ) {}

    public function ambiguousCandidates(int $activeCandidates, int $pendingCandidates): void
    {
        $this->warning('Recovery-key lookup returned an ambiguous candidate set.', [
            'active_candidate_count' => $activeCandidates,
            'pending_candidate_count' => $pendingCandidates,
        ]);
    }

    public function storedLookupMismatch(string $recordType, int $recordId): void
    {
        $this->warning('Recovery-key lookup material changed or failed integrity validation.', [
            'record_type' => $recordType,
            'record_id' => $recordId,
        ]);
    }

    public function bcryptMismatch(string $recordType, int $recordId): void
    {
        $this->warning('Recovery-key HMAC matched but bcrypt verification failed.', [
            'record_type' => $recordType,
            'record_id' => $recordId,
        ]);
    }

    /**
     * Add request correlation while keeping all credential-derived values out of the log context.
     *
     * @param  array<string, int|string>  $context
     */
    private function warning(string $message, array $context): void
    {
        $this->logs->channel('security_operations')->warning($message, [
            ...$context,
            'pid' => getmypid() ?: null,
            'correlation_id' => $this->correlationContext->correlationId(),
        ]);
    }
}
