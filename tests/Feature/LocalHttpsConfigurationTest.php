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

    public function test_supplied_nginx_https_server_emits_the_baseline_security_headers(): void
    {
        $nginxConfiguration = file_get_contents(base_path('docker/nginx/default.conf'));

        $this->assertIsString($nginxConfiguration);
        $this->assertStringContainsString(
            'add_header Strict-Transport-Security "max-age=31536000" always;',
            $nginxConfiguration,
        );
        $this->assertStringContainsString('add_header X-Content-Type-Options "nosniff" always;', $nginxConfiguration);
        $this->assertStringContainsString('add_header X-Frame-Options "SAMEORIGIN" always;', $nginxConfiguration);
        $this->assertStringContainsString(
            'add_header Referrer-Policy "strict-origin-when-cross-origin" always;',
            $nginxConfiguration,
        );
        $this->assertStringNotContainsString('Content-Security-Policy', $nginxConfiguration);
        $this->assertMatchesRegularExpression(
            '#location = /__laac/csp-report \{[^}]*client_max_body_size 16k;[^}]*'
            .'fastcgi_param SCRIPT_FILENAME \$realpath_root/index\.php;[^}]*\}#s',
            $nginxConfiguration,
        );
        $this->assertStringContainsString('client_max_body_size 32m;', $nginxConfiguration);
    }
}
