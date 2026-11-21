<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameHouse\Auctions\FreezeHouseAuctionTerms;
use App\Application\GameHouse\Auctions\ReadHouseAuctionPricing;
use App\Domain\GameHouse\HouseBidPolicy;
use App\Models\GameHouse\GameHouse;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HouseAuctionTermsTest extends TestCase
{
    public function test_terms_freeze_town_pricing_and_requirements_without_float_rounding(): void
    {
        config()->set([
            'game-houses.auctions.pricing_path' => resource_path('game-houses/pricing.example.json'),
            'game-houses.auctions.duration_hours' => 24,
            'game-houses.auctions.minimum_level' => 8,
        ]);
        $house = new GameHouse(['size' => 59, 'town_id' => '999']);
        $terms = app(FreezeHouseAuctionTerms::class)->freeze($house);
        $this->assertSame(59000, $terms->minimumPrice);
        $this->assertSame(1000, $terms->pricePerSqm);
        $this->assertSame(86400, $terms->durationSeconds);
        config()->set('game-houses.auctions.minimum_level', 100);
        $this->assertSame(8, $terms->minimumLevel);
        $this->assertSame(100, app(FreezeHouseAuctionTerms::class)->freeze($house)->minimumLevel);
        $townTerms = app(FreezeHouseAuctionTerms::class)->freeze(new GameHouse(['size' => 59, 'town_id' => '1']));
        $this->assertSame(88500, $townTerms->minimumPrice);
    }

    public function test_overflow_and_missing_area_cannot_become_zero_price_auctions(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(FreezeHouseAuctionTerms::class)->freeze(new GameHouse(['size' => PHP_INT_MAX, 'town_id' => '1']));
    }

    public function test_malformed_configuration_is_rejected_instead_of_becoming_a_default(): void
    {
        config()->set('game-houses.auctions.duration_hours', '1e3');
        $this->expectException(InvalidArgumentException::class);
        app(FreezeHouseAuctionTerms::class)->freeze(new GameHouse(['size' => 1, 'town_id' => '1']));
    }

    public function test_empty_premium_setting_cannot_silently_remove_the_requirement(): void
    {
        config()->set('game-houses.auctions.premium_required', '');
        $this->expectException(InvalidArgumentException::class);
        app(FreezeHouseAuctionTerms::class)->freeze(new GameHouse(['size' => 1, 'town_id' => '1']));
    }

    public function test_no_area_and_unreadable_price_file_are_rejected(): void
    {
        $action = app(FreezeHouseAuctionTerms::class);
        try {
            $action->freeze(new GameHouse(['size' => 0, 'town_id' => '1']));
            $this->fail('Zero area must not start an auction.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('area', $exception->getMessage());
        }
        config()->set('game-houses.auctions.pricing_path', '/missing-house-price-file.json');
        $this->expectException(InvalidArgumentException::class);
        $action->freeze(new GameHouse(['size' => 1, 'town_id' => '1']));
    }

    public function test_bid_minimum_and_own_increase_use_exact_bounded_integers(): void
    {
        $policy = new HouseBidPolicy;
        $this->assertSame(1000, $policy->calculateMinimumBid(1000, null, 100));
        $this->assertSame(1300, $policy->calculateMinimumBid(1000, 1200, 100));
        $this->assertSame(100, $policy->calculateAdditionalReservation(1300, 1200));
        $this->assertSame(1300, $policy->calculateAdditionalReservation(1300, 0));
        $this->expectException(InvalidArgumentException::class);
        $policy->calculateMinimumBid(1000, PHP_INT_MAX, 100);
    }

    public function test_anti_sniping_is_bounded_and_never_reopens_a_closed_auction(): void
    {
        $policy = new HouseBidPolicy;
        $this->assertSame(1300, $policy->calculateDeadline(1000, 900, 300, 1600));
        $this->assertSame(1600, $policy->calculateDeadline(1500, 1450, 300, 1600));
        $this->assertSame(1000, $policy->calculateDeadline(1000, 1000, 300, 1600));
        $this->assertSame(1000, $policy->calculateDeadline(1000, 900, 0, 1600));
    }

    #[DataProvider('invalidPriceLists')]
    public function test_entire_price_schema_is_validated_before_using_the_default(string $json): void
    {
        $files = $this->createMock(Filesystem::class);
        $files->expects($this->once())->method('isFile')->willReturn(true);
        $files->expects($this->once())->method('size')->willReturn(strlen($json));
        $files->expects($this->once())->method('get')->willReturn($json);
        $reader = new ReadHouseAuctionPricing(config(), $files);
        $this->expectException(InvalidArgumentException::class);
        $reader->getRate('999');
    }

    public static function invalidPriceLists(): array
    {
        return [
            ['broken'], ['[]'], ['{}'], ['{"price_per_sqm":1000,"towns":[]}'],
            ['{"price_per_sqm":"1000","towns":{}}'], ['{"price_per_sqm":1.5,"towns":{}}'],
            ['{"price_per_sqm":-1,"towns":{}}'], ['{"price_per_sqm":2147483648,"towns":{}}'],
            ['{"price_per_sqm":1000,"towns":{"01":2000}}'],
            ['{"price_per_sqm":1000,"towns":{"1":false}}'],
            ['{"price_per_sqm":1000,"towns":{},"typo":true}'],
        ];
    }
}
