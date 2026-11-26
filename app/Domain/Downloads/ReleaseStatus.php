<?php

declare(strict_types=1);

namespace App\Domain\Downloads;

enum ReleaseStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Withdrawn = 'withdrawn';

    public const array RESOURCE_DELETABLE_STATUSES = [self::Draft->value, self::Withdrawn->value];
}
