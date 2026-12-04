<?php

declare(strict_types=1);

namespace App\Filament\Pages\Sections;

use App\Domain\ItemShop\ShopOrderState;
use App\Livewire\Admin\GameBridgeTest;
use App\Models\ItemShop\ShopOrder;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Illuminate\Contracts\Cache\Repository;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ItemShopStatusSection
{
    public function __construct(
        private Repository $cache,
        private StripePaymentStatusSection $stripe,
    ) {}

    /** Show local worker diagnostics without querying the game server. */
    public function make(bool $canProbe): Section
    {
        $oldest = ShopOrder::query()->whereIn('state', [
            ShopOrderState::Pending, ShopOrderState::Retryable, ShopOrderState::Review,
        ])
            ->oldest('created_at')->first(['created_at']);
        $lastRun = $this->cache->get('item-shop.processor.last-run');

        $enabled = (bool) config('item-shop.enabled');

        return Section::make('Item Shop')->schema([
            Text::make('Storefront: '.($enabled ? 'enabled' : 'disabled')),
            Text::make('Processing schedule: '.config('item-shop.schedule')),
            Text::make('Last successful run: '.(is_string($lastRun) ? $lastRun : '—')),
            Text::make('Oldest order awaiting delivery: '.($oldest === null ? '—' : $oldest->created_at->diffForHumans())),
            Livewire::make(GameBridgeTest::class, ['forItemShop' => true])
                ->key('item-shop-roundtrip-test')->visible($enabled && $canProbe),
            $this->stripe->make($canProbe),
        ]);
    }
}
