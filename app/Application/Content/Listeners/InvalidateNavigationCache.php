<?php

declare(strict_types=1);

namespace App\Application\Content\Listeners;

use App\Application\Content\Events\ContentEntryPublished;
use App\Application\Content\NavigationCache;
use App\Domain\Content\ContentType;

final readonly class InvalidateNavigationCache
{
    public function __construct(private NavigationCache $cache) {}

    /** Clear navigation when a scheduled CMS Page becomes publicly visible. */
    public function handle(ContentEntryPublished $event): void
    {
        if ($event->type === ContentType::Page) {
            $this->cache->clear();
        }
    }
}
