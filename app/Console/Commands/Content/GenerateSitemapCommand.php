<?php

declare(strict_types=1);

namespace App\Console\Commands\Content;

use App\Application\Content\ContentOperationsLogger;
use App\Application\Content\GenerateSitemap;
use Illuminate\Console\Command;
use Throwable;

class GenerateSitemapCommand extends Command
{
    protected $signature = 'seo:sitemap:generate';

    protected $description = 'Generate and atomically publish the public XML sitemap from the SEO Catalog.';

    /** Run generation with operator-safe output while routing failure details to the content operations log. */
    public function handle(GenerateSitemap $generator, ContentOperationsLogger $logger): int
    {
        try {
            $result = $generator->generate();
        } catch (Throwable $exception) {
            $logger->sitemapGenerationFailed($exception);
            $this->error('Sitemap generation failed. Check content operations logs for details.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Sitemap published with %d URLs (%d duplicates skipped, %d bytes).',
            $result->urlCount,
            $result->duplicateCount,
            $result->byteCount,
        ));

        return self::SUCCESS;
    }
}
