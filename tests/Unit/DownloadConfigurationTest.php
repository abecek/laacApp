<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Downloads\DownloadConfiguration;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DownloadConfigurationTest extends TestCase
{
    #[DataProvider('fileLimits')]
    public function test_file_limit_accepts_bytes_and_size_units(int|string $value, int $expected): void
    {
        config()->set('downloads.max_file_bytes', $value);

        $this->assertSame($expected, app(DownloadConfiguration::class)->getMaxFileBytes());
    }

    /** @return iterable<string, array{int|string, int}> */
    public static function fileLimits(): iterable
    {
        yield 'integer bytes' => [1024, 1024];
        yield 'numeric string' => ['1073741824', 1_073_741_824];
        yield 'kilobytes' => ['100KB', 100_000];
        yield 'kibibytes' => ['100KiB', 102_400];
        yield 'megabytes' => ['100MB', 100_000_000];
        yield 'mebibytes' => ['100MiB', 104_857_600];
        yield 'gigabytes' => ['1GB', 1_000_000_000];
        yield 'binary unit with space and lowercase' => ['1 gib', 1_073_741_824];
    }

    public function test_file_limit_rejects_overflow(): void
    {
        config()->set('downloads.max_file_bytes', PHP_INT_MAX.'GB');

        $this->expectException(InvalidArgumentException::class);
        app(DownloadConfiguration::class)->getMaxFileBytes();
    }
}
