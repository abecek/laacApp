<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\SitemapGenerationResultData;
use App\Application\Settings\SettingsSnapshot;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

final readonly class GenerateSitemap
{
    public function __construct(
        private SeoPageCatalog $catalog,
        private SitemapXmlRenderer $renderer,
        private SitemapConfiguration $configuration,
        private ContentOperationsLogger $logger,
        private SettingsSnapshot $settings,
    ) {}

    /** Rebuild a published sitemap after a visibility change and report filesystem failures. */
    public function refreshPublished(): void
    {
        if ($this->configuration->enabled() && is_file($this->configuration->outputPath())) {
            try {
                $this->generate();
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Serialize scheduler and settings-driven publication of the same sitemap file.
     *
     * @throws LockTimeoutException If another process holds the publication lock past the wait time.
     * @throws RuntimeException If the complete sitemap cannot be written and published.
     * @throws Throwable If the cache backend, SEO catalog or renderer fails.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function generate(): SitemapGenerationResultData
    {
        $outputPath = $this->configuration->outputPath();

        return Cache::lock('content-sitemap:'.hash('sha256', $outputPath), 300)
            ->block(10, function () use ($outputPath): SitemapGenerationResultData {
                $this->settings->clear();

                return $this->publish($outputPath);
            });
    }

    /**
     * Render the current SEO catalog and atomically replace the file after the complete write.
     *
     * @throws Throwable
     */
    private function publish(string $outputPath): SitemapGenerationResultData
    {
        $rendered = $this->renderer->render($this->catalog->indexablePages());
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
