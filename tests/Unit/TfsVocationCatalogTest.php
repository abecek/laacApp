<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsPublicVocationPolicy;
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
    <vocation id="10" name="Warlock" fromvoc="10" />
    <vocation id="12" name="Druid" fromvoc="12" />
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

    public function test_it_resolves_classic_promotions_and_a_future_monk_without_assuming_ids_or_count(): void
    {
        $path = $this->xml(<<<'XML'
<vocations>
    <vocation id="1" name="Sorcerer" fromvoc="1" />
    <vocation id="5" name="Master Sorcerer" fromvoc="1" />
    <vocation id="9" name="Monk" fromvoc="9" />
    <vocation id="42" name="Promoted Monk" fromvoc="9" />
    <vocation id="77" name="Second Monk Promotion" fromvoc="42" />
</vocations>
XML);

        try {
            $catalog = new TfsVocationCatalog($path);
            $sorcerer = $catalog->definitionFor('5');
            $monk = $catalog->definitionFor('77');

            $this->assertSame('Master Sorcerer', $sorcerer->name);
            $this->assertSame('1', $sorcerer->groupKey);
            $this->assertSame('Sorcerer', $sorcerer->groupName);
            $this->assertSame('77', $monk->key);
            $this->assertSame('9', $monk->groupKey);
            $this->assertSame('Monk', $monk->groupName);
        } finally {
            unlink($path);
        }
    }

    public function test_it_accepts_the_zero_none_vocation_used_before_leaving_rookgaard(): void
    {
        $path = $this->xml('<vocations><vocation id="0" name="None" fromvoc="0"/></vocations>');

        try {
            $none = (new TfsVocationCatalog($path))->definitionFor('0');

            $this->assertSame('None', $none->name);
            $this->assertSame('0', $none->groupKey);
            $this->assertSame('None', $none->groupName);
        } finally {
            unlink($path);
        }
    }

    public function test_nekiro_policy_presents_technical_druid_forms_as_druid(): void
    {
        $path = $this->xml(<<<'XML'
<vocations>
    <vocation id="12" name="Druid" fromvoc="12" />
    <vocation id="20" name="Werewolf Form Druid" fromvoc="20" />
    <vocation id="21" name="Elder Form Druid" fromvoc="21" />
    <vocation id="23" name="Cobra Form Druid" fromvoc="23" />
</vocations>
XML);

        try {
            $catalog = new TfsVocationCatalog($path);
            $policy = new NekiroTfsPublicVocationPolicy($catalog, [
                '20' => '12',
                '21' => '12',
                '23' => '12',
            ]);

            foreach (['20', '21', '23'] as $sourceKey) {
                $source = $catalog->definitionFor($sourceKey);
                $public = $policy->presentationFor($sourceKey);

                $this->assertNotSame('Druid', $source->name);
                $this->assertSame($sourceKey, $source->groupKey);
                $this->assertSame('Druid', $public->name);
                $this->assertSame('12', $public->groupKey);
                $this->assertSame('Druid', $public->groupName);
            }
        } finally {
            unlink($path);
        }
    }

    public function test_open_source_policy_does_not_alias_installation_specific_vocations_by_default(): void
    {
        $path = $this->xml(<<<'XML'
<vocations>
    <vocation id="12" name="Druid" fromvoc="12" />
    <vocation id="20" name="Werewolf Form Druid" fromvoc="20" />
</vocations>
XML);

        try {
            $public = (new NekiroTfsPublicVocationPolicy(new TfsVocationCatalog($path)))
                ->presentationFor('20');

            $this->assertSame('Werewolf Form Druid', $public->name);
            $this->assertSame('20', $public->groupKey);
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
        yield 'missing fromvoc' => ['<vocations><vocation id="12" name="Druid"/></vocations>'];
        yield 'duplicate id' => [
            '<vocations><vocation id="12" name="Druid" fromvoc="12"/>'
            .'<vocation id="12" name="Other" fromvoc="12"/></vocations>',
        ];
        yield 'undefined fromvoc' => [
            '<vocations><vocation id="12" name="Druid" fromvoc="99"/></vocations>',
        ];
        yield 'cyclic fromvoc' => [
            '<vocations><vocation id="12" name="Druid" fromvoc="13"/>'
            .'<vocation id="13" name="Other" fromvoc="12"/></vocations>',
        ];
        yield 'malformed' => ['<vocations><vocation id="12" name="Druid" fromvoc="12"></vocations>'];
    }

    public function test_it_rejects_a_vocation_key_absent_from_the_server_catalog(): void
    {
        $path = $this->xml('<vocations><vocation id="12" name="Druid" fromvoc="12"/></vocations>');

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
