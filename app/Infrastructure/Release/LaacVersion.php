<?php

declare(strict_types=1);

namespace App\Infrastructure\Release;

use Illuminate\Contracts\Foundation\Application;

final readonly class LaacVersion
{
    public const string FIRST_RELEASE = '1.0.0';

    public const string METADATA_PATH = 'bootstrap/cache/laac-version';

    public function __construct(
        private Application $app,
        private GitBuildVersion $git,
    ) {}

    public function current(): string
    {
        if ($this->app->environment('local')) {
            $checkoutVersion = $this->git->forCheckout($this->app->basePath());
            if ($checkoutVersion !== null) {
                return $checkoutVersion;
            }
        }

        $path = $this->app->basePath(self::METADATA_PATH);
        $version = is_readable($path) ? trim((string) file_get_contents($path)) : '';

        return preg_match('/^v[0-9]+\.[0-9]+\.[0-9]+(?:-dev(?:\.[0-9]+)?(?:\+g[a-f0-9]{10,64})?)?$/D', $version)
            ? $version
            : 'v'.self::FIRST_RELEASE.'-dev';
    }
}
