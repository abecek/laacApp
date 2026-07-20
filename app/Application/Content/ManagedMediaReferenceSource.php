<?php

declare(strict_types=1);

namespace App\Application\Content;

interface ManagedMediaReferenceSource
{
    /** Yield paths that orphan cleanup must preserve. */
    public function protectedPaths(): iterable;
}
