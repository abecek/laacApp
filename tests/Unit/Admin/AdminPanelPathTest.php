<?php

declare(strict_types=1);

namespace Tests\Unit\Admin;

use App\Application\Admin\AdminPanelPath;
use PHPUnit\Framework\TestCase;

class AdminPanelPathTest extends TestCase
{
    public function test_default_and_empty_values_fall_back_to_admin(): void
    {
        $path = new AdminPanelPath;

        $this->assertSame('admin', $path->normalize(null));
        $this->assertSame('admin', $path->normalize(''));
        $this->assertSame('admin', $path->normalize('   '));
        $this->assertSame('admin', $path->normalize('///'));
    }

    public function test_path_trims_whitespace_and_slashes(): void
    {
        $path = new AdminPanelPath;

        $this->assertSame('secretAdmin', $path->normalize(' /secretAdmin/ '));
    }

    public function test_single_segment_letters_numbers_underscores_and_dashes_are_allowed(): void
    {
        $path = new AdminPanelPath;

        $this->assertSame('secret_Admin-42', $path->normalize('secret_Admin-42'));
    }

    public function test_invalid_or_multi_segment_paths_fall_back_to_admin(): void
    {
        $path = new AdminPanelPath;

        $this->assertSame('admin', $path->normalize('secret/admin'));
        $this->assertSame('admin', $path->normalize('secret admin'));
        $this->assertSame('admin', $path->normalize('../secret'));
    }
}
