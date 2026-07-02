<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    public function test_application_name_can_be_normalized(): void
    {
        $applicationName = 'LAAC Account Maker';

        $this->assertSame('laac-account-maker', str($applicationName)->slug()->toString());
    }
}
