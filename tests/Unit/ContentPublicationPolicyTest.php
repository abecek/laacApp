<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Content\ContentPublicationPolicy;
use App\Domain\Content\ContentStatus;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ContentPublicationPolicyTest extends TestCase
{
    public function test_scheduled_content_requires_a_publication_date(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ContentPublicationPolicy)->assertValid(ContentStatus::Scheduled, null);
    }

    public function test_published_content_rejects_a_future_publication_date(): void
    {
        $now = CarbonImmutable::parse('2026-07-18 12:00:00');

        $this->expectException(InvalidArgumentException::class);

        (new ContentPublicationPolicy)->assertValid(ContentStatus::Published, $now->addMinute(), $now);
    }

    public function test_due_scheduled_content_is_effectively_published_without_state_mutation(): void
    {
        $now = CarbonImmutable::parse('2026-07-18 12:00:00');
        $policy = new ContentPublicationPolicy;

        $this->assertTrue($policy->isEffectivelyPublished(ContentStatus::Scheduled, $now->subMinute(), $now));
        $this->assertFalse($policy->isEffectivelyPublished(ContentStatus::Scheduled, $now->addMinute(), $now));
        $this->assertFalse($policy->isEffectivelyPublished(ContentStatus::Draft, $now->subMinute(), $now));
    }
}
