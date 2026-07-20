<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Content\ContentPublicationConfiguration;
use Tests\TestCase;

class ContentPublicationConfigurationTest extends TestCase
{
    public function test_it_returns_safe_publication_defaults(): void
    {
        $configuration = $this->app->make(ContentPublicationConfiguration::class);

        $this->assertTrue($configuration->enabled());
        $this->assertSame('*/10 * * * *', $configuration->schedule());
        $this->assertSame(100, $configuration->batchSize());
    }

    public function test_it_normalizes_blank_schedule_and_batch_limits(): void
    {
        config([
            'content.publication.schedule' => '  ',
            'content.publication.batch_size' => 0,
        ]);

        $configuration = $this->app->make(ContentPublicationConfiguration::class);

        $this->assertSame('*/10 * * * *', $configuration->schedule());
        $this->assertSame(1, $configuration->batchSize());

        config()->set('content.publication.batch_size', 5_000);

        $this->assertSame(1_000, $configuration->batchSize());
    }
}
