<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Downloads\DownloadsContentPlacement;
use App\Models\AdminUser;
use App\Models\Content\ContentEntry;
use App\Models\Content\ContentEntryTranslation;
use Throwable;

final readonly class CmsPageEditor
{
    public function __construct(
        private ContentEntryEditor $entries,
        private NavigationCache $navigationCache,
        private DownloadsContentPlacement $downloadsPlacement,
    ) {}

    /** Load the localized values used to edit a saved CMS page. */
    public function getFormTranslations(ContentEntry $page): array
    {
        $page->loadMissing('translations');

        return $page->translations->mapWithKeys(
            fn (ContentEntryTranslation $translation): array => [
                $translation->locale => [
                    'title' => $translation->title,
                    'slug' => $translation->slug,
                    'body' => $this->downloadsPlacement->getEditorBody($page, $translation),
                    'seo_title' => $translation->seo_title,
                    'meta_description' => $translation->meta_description,
                    'is_indexable' => $translation->is_indexable,
                ],
            ],
        )->all();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    public function save(AdminUser $actor, ?ContentEntry $page, array $data): ContentEntry
    {
        $previousSlugs = $page?->translations()->pluck('slug', 'locale')->sortKeys()->all();
        $savedPage = $this->entries->savePage(
            $actor,
            $page,
            [...$data, 'type' => 'page', 'category_id' => null],
        );
        $this->navigationCache->clear();
        if ($savedPage->system_key === 'downloads'
            || ($previousSlugs !== null
                && $previousSlugs !== $savedPage->translations->pluck('slug', 'locale')->sortKeys()->all())) {
            $this->refreshSitemap();
        }

        return $savedPage;
    }

    public function delete(AdminUser $actor, ContentEntry $page): void
    {
        $this->entries->delete($actor, $page);
        $this->navigationCache->clear();
    }

    public function restore(AdminUser $actor, ContentEntry $page): void
    {
        $this->entries->restore($actor, $page);
        $this->navigationCache->clear();
    }

    /** Refresh an existing sitemap after changes to CMS page URLs. */
    private function refreshSitemap(): void
    {
        $configuration = app(SitemapConfiguration::class);
        if ($configuration->enabled() && is_file($configuration->outputPath())) {
            try {
                app(GenerateSitemap::class)->generate();
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
