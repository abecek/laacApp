<?php

declare(strict_types=1);

namespace App\Domain\Content;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ContentPublicationPolicy
{
    /**
     * Assert that editorial state and publication time form a valid workflow state.
     */
    public function assertValid(
        ContentStatus $status,
        ?CarbonImmutable $publishedAt,
        ?CarbonImmutable $now = null,
    ): void {
        $now ??= CarbonImmutable::now();

        if ($status === ContentStatus::Scheduled && $publishedAt === null) {
            throw new InvalidArgumentException('Scheduled content requires a publication date.');
        }

        if ($status === ContentStatus::Published && ($publishedAt === null || $publishedAt->isAfter($now))) {
            throw new InvalidArgumentException(
                'Published content requires a publication date that is not in the future.'
            );
        }
    }

    /**
     * Determine visibility without requiring a scheduler to mutate a due scheduled record.
     */
    public function isEffectivelyPublished(
        ContentStatus $status,
        ?CarbonImmutable $publishedAt,
        ?CarbonImmutable $now = null,
    ): bool {
        $now ??= CarbonImmutable::now();

        return in_array($status, [ContentStatus::Scheduled, ContentStatus::Published], true)
            && $publishedAt !== null
            && ! $publishedAt->isAfter($now);
    }
}
