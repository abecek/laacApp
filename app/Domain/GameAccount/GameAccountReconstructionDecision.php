<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

final readonly class GameAccountReconstructionDecision
{
    public function __construct(
        public GameAccountReconstructionStatus $status,
        public ?GameAccountReconstructionConflict $conflict = null,
    ) {}
}
