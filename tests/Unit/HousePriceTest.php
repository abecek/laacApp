<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameHouse\HousePrice;
use App\Models\GameHouse\GameHouse;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HousePriceTest extends TestCase
{
    #[DataProvider('referencePrices')]
    public function test_native_reference_price_respects_configuration_and_integer_safety(
        int|string|null $rate,
        int $area,
        ?int $expected,
    ): void {
        config()->set(['game-houses.mode' => 'read', 'game-houses.native_price_per_sqm' => $rate]);
        $this->assertSame($expected, app(HousePrice::class)->getAmount(new GameHouse(['size' => $area])));
    }

    public static function referencePrices(): array
    {
        return [[1000, 59, 59000], ['1000', 59, 59000], [0, 59, 0], [-1, 59, null],
            [null, 59, null], ['', 59, null], [1000, 0, null], [1000, -1, null],
            [2, PHP_INT_MAX, null], [1, PHP_INT_MAX, PHP_INT_MAX]];
    }

    #[DataProvider('invalidRates')]
    public function test_invalid_rate_is_diagnosable_but_does_not_render_a_free_house(mixed $rate): void
    {
        config()->set(['game-houses.mode' => 'read', 'game-houses.native_price_per_sqm' => $rate]);
        $house = new GameHouse(['size' => 59]);
        $this->assertSame('Unavailable', app(HousePrice::class)->getLabel($house));
        $this->expectException(InvalidArgumentException::class);
        app(HousePrice::class)->getAmount($house);
    }

    public static function invalidRates(): array
    {
        return [[-2], [1.5], [true], ['1e3'], ['01'], [' 1000'], ['2147483648'], ['bad'], [[]]];
    }

    public function test_price_label_does_not_round_large_integers_or_supply_future_auction_terms(): void
    {
        config()->set(['game-houses.mode' => 'read', 'game-houses.native_price_per_sqm' => 1]);
        $house = new GameHouse(['size' => PHP_INT_MAX]);
        $this->assertSame('9,223,372,036,854,775,807 gold', app(HousePrice::class)->getLabel($house));
        config()->set('game-houses.mode', 'read_write');
        $this->assertNull(app(HousePrice::class)->getAmount($house));
    }
}
