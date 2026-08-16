<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Laac\TfsGameDriver\TfsVocationCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TfsVocationCatalogTest extends TestCase
{
    public function test_it_maps_the_server_vocation_id_to_its_name(): void
    {
        $path = $this->xml(<<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<vocations>
    <vocation id="10" name="Warlock" />
    <vocation id="12" name="Druid" />
</vocations>
XML);

        try {
            $catalog = new TfsVocationCatalog($path);

            $this->assertSame('Warlock', $catalog->nameFor('10'));
            $this->assertSame('Druid', $catalog->nameFor('12'));
        } finally {
            unlink($path);
        }
    }

    #[DataProvider('invalidCatalogs')]
    public function test_it_rejects_untrusted_or_ambiguous_xml(string $xml): void
    {
        $path = $this->xml($xml);

        try {
            (new TfsVocationCatalog($path))->ensureIsValid();
            $this->fail('Invalid vocation XML was accepted.');
        } catch (GameDriverOperationException $exception) {
            $this->assertSame(GameDriverFailureCategory::ConfigurationInvalid, $exception->failureCategory);
        } finally {
            unlink($path);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidCatalogs(): iterable
    {
        yield 'doctype' => ['<!DOCTYPE vocations [<!ENTITY secret SYSTEM "file:///etc/passwd">]><vocations/>'];
        yield 'duplicate id' => ['<vocations><vocation id="12" name="Druid"/><vocation id="12" name="Other"/></vocations>'];
        yield 'malformed' => ['<vocations><vocation id="12" name="Druid"></vocations>'];
    }

    public function test_it_rejects_a_vocation_key_absent_from_the_server_catalog(): void
    {
        $path = $this->xml('<vocations><vocation id="12" name="Druid"/></vocations>');

        try {
            (new TfsVocationCatalog($path))->nameFor('99');
            $this->fail('An undefined vocation key was accepted.');
        } catch (GameDriverOperationException $exception) {
            $this->assertSame(GameDriverFailureCategory::ConfigurationInvalid, $exception->failureCategory);
        } finally {
            unlink($path);
        }
    }

    private function xml(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'laac-vocations-test-');
        $this->assertIsString($path);
        file_put_contents($path, $contents);

        return $path;
    }
}
