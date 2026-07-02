<?php

declare(strict_types=1);

namespace App\Support\Correlation;

class CorrelationContext
{
    private ?string $correlationId = null;

    /**
     * Stores the current request identifier for services that should not depend on the HTTP request.
     */
    public function setCorrelationId(string $correlationId): void
    {
        $this->correlationId = $correlationId;
    }

    /**
     * Returns the active request identifier when code is running inside a correlated lifecycle.
     */
    public function correlationId(): ?string
    {
        return $this->correlationId;
    }

    /**
     * Removes lifecycle state so reused workers cannot expose an identifier from earlier work.
     */
    public function clear(): void
    {
        $this->correlationId = null;
    }
}
