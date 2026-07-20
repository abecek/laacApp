<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\SeoPageData;
use App\Application\Content\SeoPageProviderInterface;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Domain\Consent\AgreementKey;
use App\Domain\Consent\AgreementStatus;
use App\Models\Consent\Agreement;
use App\Models\Consent\AgreementVersion;
use App\Models\Consent\AgreementVersionTranslation;
use App\Models\Content\SeoPage;
use App\Models\Content\SeoPageTranslation;
use Carbon\CarbonImmutable;

/**
 * Expose Server Rules through the SEO catalog using only real current agreement translations.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class AgreementSeoPageProvider implements SeoPageProviderInterface
{
    public function __construct(
        private PublicLocaleRegistry $locales,
        private PublicLocalizedUrlGenerator $urls,
    ) {}

    public function indexablePages(): iterable
    {
        $page = SeoPage::query()
            ->with('translations')
            ->where('key', 'public.server-rules')
            ->where('is_active', true)
            ->where('is_indexable', true)
            ->first();
        $agreement = Agreement::query()
            ->where('key', AgreementKey::SERVER_RULES)
            ->where('status', AgreementStatus::Active->value)
            ->first();

        if (! $page instanceof SeoPage || ! $agreement instanceof Agreement) {
            return;
        }

        $version = AgreementVersion::query()
            ->with('translations')
            ->whereBelongsTo($agreement)
            ->where('status', AgreementStatus::Active->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->first();

        if (! $version instanceof AgreementVersion) {
            return;
        }

        $alternates = $version->translations
            ->filter(fn (AgreementVersionTranslation $translation): bool => (
                $this->locales->supports($translation->locale)
            ))
            ->mapWithKeys(fn (AgreementVersionTranslation $translation): array => [
                $translation->locale => $this->urls->forRoute('server.rules', [], $translation->locale),
            ])->all();
        $seoFallback = $page->translations->firstWhere('locale', $this->locales->fallback());

        foreach ($version->translations as $translation) {
            if (! $this->locales->supports($translation->locale)) {
                continue;
            }

            $seo = $page->translations->firstWhere('locale', $translation->locale) ?? $seoFallback;
            $seoUpdatedAt = $seo instanceof SeoPageTranslation ? $seo->updated_at : $page->updated_at;

            yield new SeoPageData(
                source: 'agreement',
                sourceId: AgreementKey::SERVER_RULES,
                locale: $translation->locale,
                canonicalUrl: $alternates[$translation->locale],
                alternates: $alternates,
                seoTitle: (string) ($seo?->seo_title ?: $translation->title),
                metaDescription: $seo?->meta_description,
                lastModifiedAt: max(
                    CarbonImmutable::instance($page->updated_at),
                    CarbonImmutable::instance($seoUpdatedAt),
                    CarbonImmutable::instance($translation->updated_at),
                    CarbonImmutable::instance($version->published_at),
                ),
            );
        }
    }
}
