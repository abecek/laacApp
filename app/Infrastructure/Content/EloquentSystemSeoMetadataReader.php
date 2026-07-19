<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\PublicSeoMetadataData;
use App\Application\Content\SystemSeoMetadataReaderInterface;
use App\Application\Localization\PublicLocaleRegistry;
use App\Models\Content\SeoPage;

final readonly class EloquentSystemSeoMetadataReader implements SystemSeoMetadataReaderInterface
{
    public function __construct(private PublicLocaleRegistry $locales) {}

    public function forRoute(string $routeName, string $locale): PublicSeoMetadataData
    {
        $page = SeoPage::query()
            ->with('translations')
            ->where('route_name', $routeName)
            ->where('is_active', true)
            ->first();

        if (! $page instanceof SeoPage) {
            return new PublicSeoMetadataData(null, null);
        }

        $translation = $page->translations->firstWhere('locale', $locale);
        $fallback = $page->translations->firstWhere('locale', $this->locales->fallback());

        return new PublicSeoMetadataData(
            $translation?->seo_title ?: $fallback?->seo_title,
            $translation?->meta_description ?: $fallback?->meta_description,
        );
    }
}
