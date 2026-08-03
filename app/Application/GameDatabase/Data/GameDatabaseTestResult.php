<?php

declare(strict_types=1);

namespace App\Application\GameDatabase\Data;

use App\Domain\GameDatabase\GameDatabaseFailureCategory;
use App\Domain\GameDatabase\GameDatabaseTestStatus;
use App\Domain\GameDatabase\GameDatabaseTransport;

readonly class GameDatabaseTestResult
{
    public function __construct(
        public GameDatabaseTestStatus $status,
        public GameDatabaseTransport $transport,
        public string $message,
        public ?int $durationMilliseconds = null,
        public ?GameDatabaseFailureCategory $failureCategory = null,
    ) {}

    public function successful(): bool
    {
        return $this->status === GameDatabaseTestStatus::Successful;
    }

    public function failed(): bool
    {
        return $this->status === GameDatabaseTestStatus::Failed;
    }
}
