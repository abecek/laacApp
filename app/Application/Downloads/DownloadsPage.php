<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use App\Application\Content\ContentBodyRenderer;
use App\Application\Content\Data\PublicPostDetailData;
use App\Models\Content\ContentEntry;
use App\Models\Downloads\DownloadResource;
use Carbon\CarbonImmutable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class DownloadsPage
{
    public const string KEY = 'downloads';

    public function __construct(
        private ContentBodyRenderer $renderer,
        private DownloadsContentPlacement $placement,
        private ReleaseCatalog $catalog,
        private ReleaseTransfer $transfer,
    ) {}

    public function isVisible(): bool
    {
        return ContentEntry::query()->where('system_key', self::KEY)->effectivelyPublished()->exists();
    }

    /** Resolve the CMS alias and the generated alias used by the original registration migration. */
    public function isPublishedCmsAlias(string $slug): bool
    {
        if ($slug === self::KEY) {
            return $this->isVisible();
        }

        if (! str_starts_with($slug, 'laac-downloads-')) {
            return false;
        }

        $entry = ContentEntry::query()->where('system_key', self::KEY)->effectivelyPublished()->first();

        return $entry !== null && $slug === 'laac-downloads-'.$entry->id;
    }

    /** Resolve the library placement from the sanitized body of the selected translation. */
    public function getLayout(ContentEntry $entry, PublicPostDetailData $page): ?array
    {
        if ($entry->system_key !== self::KEY) {
            return null;
        }

        $translation = $entry->translations->firstWhere('locale', $page->localization->resolvedLocale);
        $body = $this->renderer->render($page->body, $page->localization->bodyFormat);
        $slots = $this->placement->getSlots($body, $translation?->download_library_position);

        return [
            ...$slots,
            'items' => $entry->download_library_enabled ? $this->getItems() : null,
            'descriptionBody' => implode(' ', [$slots['before'], $slots['beside'], $slots['after']]),
        ];
    }

    private function getItems(): array
    {
        $now = CarbonImmutable::now('UTC');
        $items = [];
        foreach (DownloadResource::query()->orderBy('id')->cursor() as $resource) {
            $release = $this->catalog->getCurrent($resource, $this->catalog->getPublished($resource, $now));
            if ($release !== null) {
                $items[] = [
                    'resource' => $resource,
                    'release' => $release,
                    'ready' => $this->transfer->isReady($release),
                ];
            }
        }

        return $items;
    }
}
