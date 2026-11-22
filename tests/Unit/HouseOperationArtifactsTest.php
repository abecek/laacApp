<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HouseOperationArtifactsTest extends TestCase
{
    #[DataProvider('variants')]
    public function test_house_patch_is_self_contained_versioned_and_protects_ambiguous_house_saves(
        string $variant,
    ): void {
        $directory = dirname(__DIR__, 2).'/integrations/tfs/patches/'.$variant.'/';
        $patch = (string) file_get_contents($directory.'003-house-auctions.diff');
        $manifest = json_decode((string) file_get_contents($directory.'house-baseline.json'),
            true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($variant, $manifest['variant']);
        $this->assertSame(hash('sha256', $patch), $manifest['patch_sha256']);
        $this->assertSame('002-durable-engine-operations.diff', $manifest['requires']);
        $this->assertStringContainsString('diff --git a/src/houseoperations.inc b/src/houseoperations.inc', $patch);
        $this->assertStringContainsString('housesReadyForSave()', $patch);
        $this->assertStringContainsString('house_operation_pending', $patch);
        $this->assertStringContainsString('INSERT INTO engine_house_owners', $patch);
        $this->assertStringContainsString('validateHouseRequest, prepareHouse, persistHouse', $patch);
        $this->assertStringContainsString('diff --git a/src/operationlua.inc b/src/operationlua.inc', $patch);
        $this->assertStringContainsString('maximumOperationPayloadFields = 32', $patch);
        $this->assertStringContainsString('request.payload.size() > maximumOperationPayloadFields', $patch);
        $this->assertStringNotContainsString('/home/mike/', $patch);
        $this->assertStringNotContainsString('C:/otsDev/', $patch);
        if ($variant === 'forgottenserver-1.6') {
            $this->assertStringContainsString('getString(ConfigManager::HOUSE_RENT_PERIOD)', $patch);
            $this->assertStringNotContainsString('g_config.getString', $patch);
            $this->assertStringNotContainsString('asLowerCaseString', $patch);
        }
    }

    #[DataProvider('variants')]
    public function test_resale_patch_matches_its_manifest_and_profile_storage(string $variant): void
    {
        $directory = dirname(__DIR__, 2).'/integrations/tfs/patches/'.$variant.'/';
        $patch = (string) file_get_contents($directory.'004-house-sales.diff');
        $manifest = json_decode((string) file_get_contents($directory.'sale-baseline.json'),
            true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($variant, $manifest['variant']);
        $this->assertSame(hash('sha256', $patch), $manifest['patch_sha256']);
        $this->assertSame('003-house-auctions.diff', $manifest['requires']);
        $this->assertStringContainsString('house.sale.reserve.v1', $patch);
        $this->assertStringContainsString('house.sale.settle.v1', $patch);
        $this->assertStringContainsString('request.payload.size() != 26', $patch);
        $this->assertStringContainsString('saveHouseSaleTilesInTransaction', $patch);
        $this->assertStringContainsString('saveHouseSaleRecipientInTransaction', $patch);
        $this->assertStringContainsString('pendingHouseSales.emplace', $patch);
        $table = str_starts_with($variant, 'nekiro') ? 'player_depotlockeritems' : 'player_inboxitems';
        $this->assertStringContainsString('DELETE FROM `'.$table.'`', $patch);
        $this->assertStringNotContainsString('/mnt/c/otsDev/', $patch);
    }

    /** @return list<array{string}> */
    public static function variants(): array
    {
        return [['nekiro-1.5-8.6'], ['nekiro-1.5-8.6-ek'], ['forgottenserver-1.4.2'], ['forgottenserver-1.6']];
    }
}
