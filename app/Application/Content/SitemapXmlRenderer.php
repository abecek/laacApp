<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\SeoPageData;
use App\Application\Localization\PublicLocaleRegistry;
use DOMDocument;
use DOMElement;
use DOMException;
use LengthException;
use UnexpectedValueException;

final readonly class SitemapXmlRenderer
{
    private const string SITEMAP_NAMESPACE = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    private const string XHTML_NAMESPACE = 'http://www.w3.org/1999/xhtml';

    private const int MAX_URLS = 50_000;

    private const int MAX_BYTES = 52_428_800;

    public function __construct(
        private PublicLocaleRegistry $locales,
        private SitemapConfiguration $configuration,
    ) {}

    /**
     * Build one protocol-compliant sitemap while deduplicating canonical URLs and enforcing publication limits.
     *
     * @param  iterable<SeoPageData>  $pages
     * @return array{xml: string, url_count: int, duplicate_count: int}
     *
     * @throws DOMException
     */
    public function render(iterable $pages): array
    {
        $uniquePages = [];
        $duplicateCount = 0;

        foreach ($pages as $page) {
            $this->assertSameOriginUrl($page->canonicalUrl);

            foreach ($page->alternates as $alternateUrl) {
                $this->assertSameOriginUrl($alternateUrl);
            }

            if (isset($uniquePages[$page->canonicalUrl])) {
                $duplicateCount++;

                continue;
            }

            $uniquePages[$page->canonicalUrl] = $page;

            if (count($uniquePages) > self::MAX_URLS) {
                throw new LengthException('Sitemap URL count exceeds the single-file protocol limit.');
            }
        }

        ksort($uniquePages);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $urlSet = $document->createElementNS(self::SITEMAP_NAMESPACE, 'urlset');
        $urlSet->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xhtml', self::XHTML_NAMESPACE);
        $document->appendChild($urlSet);

        foreach ($uniquePages as $page) {
            $urlSet->appendChild($this->urlElement($document, $page));
        }

        $xml = $document->saveXML();

        if (! is_string($xml)) {
            throw new UnexpectedValueException('Sitemap XML serialization failed.');
        }

        if (strlen($xml) > self::MAX_BYTES) {
            throw new LengthException('Sitemap XML exceeds the single-file protocol size limit.');
        }

        return [
            'xml' => $xml,
            'url_count' => count($uniquePages),
            'duplicate_count' => $duplicateCount,
        ];
    }

    /** Build one URL node with its update timestamp and available localized alternatives. */
    private function urlElement(DOMDocument $document, SeoPageData $page): DOMElement
    {
        $url = $document->createElementNS(self::SITEMAP_NAMESPACE, 'url');
        $url->appendChild($this->textElement($document, 'loc', $page->canonicalUrl));
        $url->appendChild($this->textElement($document, 'lastmod', $page->lastModifiedAt->format(DATE_ATOM)));

        foreach ($page->alternates as $locale => $alternateUrl) {
            if (! $this->locales->supports($locale)) {
                continue;
            }

            $url->appendChild($this->alternateElement(
                $document,
                $this->locales->get($locale)['html_language'],
                $alternateUrl,
            ));
        }

        $defaultUrl = $page->alternates[$this->locales->default()] ?? null;

        if (is_string($defaultUrl)) {
            $url->appendChild($this->alternateElement($document, 'x-default', $defaultUrl));
        }

        return $url;
    }

    /** Build an XHTML alternate link understood by sitemap consumers. */
    private function alternateElement(DOMDocument $document, string $language, string $url): DOMElement
    {
        $alternate = $document->createElementNS(self::XHTML_NAMESPACE, 'xhtml:link');
        $alternate->setAttribute('rel', 'alternate');
        $alternate->setAttribute('hreflang', $language);
        $alternate->setAttribute('href', $url);

        return $alternate;
    }

    /** Append XML text through a text node so reserved URL characters remain safely escaped. */
    private function textElement(DOMDocument $document, string $name, string $value): DOMElement
    {
        $element = $document->createElementNS(self::SITEMAP_NAMESPACE, $name);
        $element->appendChild($document->createTextNode($value));

        return $element;
    }

    /** Reject malformed or foreign URLs before any XML can be published. */
    private function assertSameOriginUrl(string $url): void
    {
        $expected = parse_url($this->configuration->publicUrl());
        $actual = parse_url($url);

        if (! is_array($expected) || ! is_array($actual)
            || ! in_array($actual['scheme'] ?? null, ['http', 'https'], true)
            || $actual['scheme'] !== ($expected['scheme'] ?? null)
            || ($actual['host'] ?? null) !== ($expected['host'] ?? null)
            || $this->port($actual) !== $this->port($expected)) {
            throw new UnexpectedValueException('Sitemap URLs must use the configured public application origin.');
        }
    }

    /**
     * Normalize implicit HTTP/HTTPS ports for stable origin comparison.
     *
     * @param  array<string, mixed>  $parts
     */
    private function port(array $parts): int
    {
        if (isset($parts['port']) && is_int($parts['port'])) {
            return $parts['port'];
        }

        return ($parts['scheme'] ?? null) === 'https' ? 443 : 80;
    }
}
