<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Domain\GameAccount\GameAccountFailureCategory;
use Illuminate\Database\QueryException;

final readonly class TfsWriteFailureClassifier
{
    public function classify(QueryException $exception): GameAccountFailureCategory
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'denied') || str_contains($message, 'command denied')) {
            return GameAccountFailureCategory::RuntimeWriteDenied;
        }

        return str_contains($message, 'duplicate') || str_contains($message, 'unique constraint')
            ? GameAccountFailureCategory::EmailConflict
            : GameAccountFailureCategory::SourceUnavailable;
    }
}
