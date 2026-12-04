<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EngineOperationArtifactsTest extends TestCase
{
    #[DataProvider('variants')]
    public function test_shipped_native_payload_matches_its_manifest_without_local_sources(string $variant): void
    {
        $root = dirname(__DIR__, 2).'/integrations/tfs/';
        $patch = (string) file_get_contents($root.'patches/'.$variant.'/002-durable-engine-operations.diff');
        $manifest = json_decode((string) file_get_contents(
            $root.'patches/'.$variant.'/operations-baseline.json',
        ), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($variant, $manifest['variant']);
        foreach (['engineoperations.h', 'operationpolicy.h', 'operationruntime.inc', 'operationlua.inc'] as $file) {
            $sections = explode('diff --git a/src/'.$file.' b/src/'.$file."\n", $patch);
            $this->assertCount(2, $sections);
            $body = explode('diff --git ', $sections[1], 2)[0];
            $lines = array_filter(explode("\n", $body), static function (string $line): bool {
                return str_starts_with($line, '+') && ! str_starts_with($line, '+++');
            });
            $payload = implode("\n", array_map(static fn (string $line): string => substr($line, 1), $lines))."\n";
            $this->assertSame(hash('sha256', $payload), $manifest['artifact_sha256'][$file]);
        }
        $this->assertStringContainsString('EngineOperations::persist(player, db)', $patch);
        $this->assertStringContainsString('EngineOperations::committed(player)', $patch);
        $this->assertStringContainsString('player->pendingEngineOperation', $patch);
        $this->assertStringContainsString('transactionActive', $patch);
        $this->assertStringContainsString('luaGameExecuteOperation', $patch);
        $this->assertStringContainsString('luaGameGetOperationResult', $patch);
        $this->assertStringContainsString('retryQueries = false;', $patch);
        $this->assertCount(6, $manifest['source_sha256']);
    }

    #[DataProvider('variants')]
    public function test_shipped_patches_do_not_embed_local_checkout_paths(string $variant): void
    {
        $directory = dirname(__DIR__, 2).'/integrations/tfs/patches/'.$variant;
        $files = glob($directory.'/*.diff');
        $this->assertIsArray($files);
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $contents = file_get_contents($file);
            $this->assertIsString($contents);
            $this->assertDoesNotMatchRegularExpression(
                '~(?:/home/|/Users/|/mnt/[a-z]/|\b[a-z]:/)~i',
                str_replace('\\', '/', $contents),
                $variant.'/'.basename($file),
            );
        }
    }

    public function test_installer_preserves_financial_evidence_and_does_not_modify_native_tables(): void
    {
        $sql = (string) file_get_contents(
            dirname(__DIR__, 2).'/integrations/tfs/patches/engine-operations/001_engine_operations.sql',
        );
        $this->assertSame(2, substr_count($sql, 'CREATE TABLE IF NOT EXISTS'));
        $this->assertSame(2, substr_count($sql, 'ENGINE=InnoDB'));
        $this->assertStringNotContainsString('ON DELETE CASCADE', $sql);
        $this->assertStringNotContainsString('DROP TABLE', $sql);
        $this->assertStringNotContainsString('UPDATE players', $sql);
        $this->assertStringNotContainsString('ALTER TABLE players', $sql);
    }

    /** @return iterable<string, array{string}> */
    public static function variants(): iterable
    {
        foreach (['forgottenserver-1.4.2', 'nekiro-1.5-8.6', 'forgottenserver-1.6'] as $variant) {
            yield $variant => [$variant];
        }
    }
}
