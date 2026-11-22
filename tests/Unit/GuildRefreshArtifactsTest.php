<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class GuildRefreshArtifactsTest extends TestCase
{
    public function test_plain_nekiro_ships_the_same_refresh_contract_with_its_own_source_manifest(): void
    {
        $root = dirname(__DIR__, 2).'/integrations/tfs/patches/';
        $plain = (string) file_get_contents($root.'nekiro-1.5-8.6/001-guild-runtime-refresh.diff');
        $custom = (string) file_get_contents($root.'nekiro-1.5-8.6-ek/001-guild-runtime-refresh.diff');
        $plain = $this->normalizePatch($plain);
        $this->assertSame($this->normalizePatch($custom), $plain);
        preg_match_all('~^--- a/(.+)$~m', $plain, $originalFiles);
        $this->assertNotEmpty($originalFiles[1]);

        foreach (['nekiro-1.5-8.6', 'nekiro-1.5-8.6-ek'] as $variant) {
            $manifest = json_decode((string) file_get_contents($root.$variant.'/baseline.json'),
                true, flags: JSON_THROW_ON_ERROR);

            $this->assertSame($variant, $manifest['variant']);
            $this->assertEqualsCanonicalizing($originalFiles[1], array_keys($manifest['source_sha256']));
            foreach ($manifest['source_sha256'] as $hash) {
                $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
            }
        }

        $this->assertStringContainsString('new file mode 100644', $plain);
        $this->assertStringContainsString('bool Game::refreshGuild(', $plain);
        $this->assertStringNotContainsString('/home/mike/', $plain);
    }

    /** Ignore source line offsets while preserving hunk sizes, context, and changed lines. */
    private function normalizePatch(string $patch): string
    {
        $patch = str_replace("\r\n", "\n", $patch);

        return (string) preg_replace('/^@@ -\d+(,\d+)? \+\d+(,\d+)?(?= @@)/m', '@@ -0$1 +0$2', $patch);
    }
}
