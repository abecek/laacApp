<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class GuildRefreshArtifactsTest extends TestCase
{
    public function test_nekiro_guild_refresh_patch_matches_its_source_manifest(): void
    {
        $root = dirname(__DIR__, 2).'/integrations/tfs/patches/nekiro-1.5-8.6/';
        $patch = (string) file_get_contents($root.'001-guild-runtime-refresh.diff');
        $manifest = json_decode((string) file_get_contents($root.'baseline.json'), true, flags: JSON_THROW_ON_ERROR);
        preg_match_all('~^--- a/([^\r\n]+)~m', $patch, $originalFiles);
        $this->assertNotEmpty($originalFiles[1]);
        $this->assertSame('nekiro-1.5-8.6', $manifest['variant']);
        $this->assertEqualsCanonicalizing($originalFiles[1], array_keys($manifest['source_sha256']));
        foreach ($manifest['source_sha256'] as $hash) {
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
        }

        $this->assertStringContainsString('new file mode 100644', $patch);
        $this->assertStringContainsString('bool Game::refreshGuild(', $patch);
        $this->assertStringNotContainsString('/home/mike/', $patch);
    }
}
