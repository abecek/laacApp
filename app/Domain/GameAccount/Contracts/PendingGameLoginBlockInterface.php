<?php

declare(strict_types=1);

namespace App\Domain\GameAccount\Contracts;

/**
 * Mark a provisioner that can reserve an engine account with credentials guaranteed unusable until activation.
 */
interface PendingGameLoginBlockInterface {}
