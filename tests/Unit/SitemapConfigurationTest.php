<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Content\SitemapConfiguration;
use Tests\TestCase;

class SitemapConfigurationTest extends TestCase
{
    public function test_it_exposes_enabled_nightly_generation_defaults(): void
    {
        config()->set('content.sitemap.enabled', true);
        config()->set('content.sitemap.schedule', '0 2 * * *');
        config()->set('content.sitemap.output_path', public_path('sitemap.xml'));
        $configuration = $this->app->make(SitemapConfiguration::class);

        $this->assertTrue($configuration->enabled());
        $this->assertSame('0 2 * * *', $configuration->schedule());
        $this->assertSame(public_path('sitemap.xml'), $configuration->outputPath());
        $this->assertStringEndsWith('/sitemap.xml', $configuration->publicUrl());
    }

    public function test_it_falls_back_from_blank_schedule_and_output_path(): void
    {
        config()->set('content.sitemap.schedule', '   ');
        config()->set('content.sitemap.output_path', null);
        $configuration = $this->app->make(SitemapConfiguration::class);

        $this->assertSame('0 2 * * *', $configuration->schedule());
        $this->assertSame(public_path('sitemap.xml'), $configuration->outputPath());
    }
}
