<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class LocalHttpsConfigurationTest extends TestCase
{
    public function test_testing_environment_uses_the_local_https_origin(): void
    {
        $this->assertSame('https://laac.test', config('app.url'));
        $this->assertSame('https://laac.test/storage', config('filesystems.disks.public.url'));
        $this->assertTrue((bool) config('session.secure'));
        $this->assertSame('https://laac.test', route('home'));
    }
}
