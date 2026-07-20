<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\SitemapGenerationResultData;
use RuntimeException;
use Throwable;

final readonly class GenerateSitemap
{
    public function __construct(
        private SeoPageCatalog $catalog,
        private SitemapXmlRenderer $renderer,
        private SitemapConfiguration $configuration,
        private ContentOperationsLogger $logger,
    ) {}

    /**
     * Render the current SEO Catalog and replace the public sitemap only after a complete successful write.
     *
     * @throws Throwable
     */
    public function generate(): SitemapGenerationResultData
    {
        $rendered = $this->renderer->render($this->catalog->indexablePages());
        $outputPath = $this->configuration->outputPath();
        $directory = dirname($outputPath);

        if (! is_dir($directory) || ! is_writable($directory)) {
            throw new RuntimeException('The sitemap output directory does not exist or is not writable.');
        }

        $temporaryPath = tempnam($directory, '.sitemap-');

        if (! is_string($temporaryPath)) {
            throw new RuntimeException('A temporary sitemap file could not be created.');
        }

        try {
            $written = file_put_contents($temporaryPath, $rendered['xml'], LOCK_EX);

            if ($written !== strlen($rendered['xml'])) {
                throw new RuntimeException('The complete sitemap XML could not be written.');
            }

            if (! chmod($temporaryPath, 0644)) {
                throw new RuntimeException('The sitemap file permissions could not be set.');
            }

            if (! rename($temporaryPath, $outputPath)) {
                throw new RuntimeException('The generated sitemap could not be published atomically.');
            }
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }

        $result = new SitemapGenerationResultData(
            outputPath: $outputPath,
            urlCount: $rendered['url_count'],
            duplicateCount: $rendered['duplicate_count'],
            byteCount: strlen($rendered['xml']),
        );
        $this->logger->sitemapGenerated($result);

        return $result;
    }
}
