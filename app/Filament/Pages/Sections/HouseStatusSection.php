<?php

declare(strict_types=1);

namespace App\Filament\Pages\Sections;

use App\Application\GameHouse\HouseConfiguration;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class HouseStatusSection
{
    public function __construct(private HouseConfiguration $configuration) {}

    /** Render local diagnostics only; never probe TFS as a side effect of loading an admin page. */
    public function make(): Section
    {
        try {
            $mode = $this->configuration->mode();
            $this->configuration->number('maximum_rows');
            $this->configuration->number('per_page', 100);
            $this->configuration->number('stale_after_seconds');
            $this->configuration->nativePricePerSqm();
            $description = $mode === 'read' ? 'Read-only catalog. No engine-operations patch or house bridge is required.'
                : 'Write mode is not ready: durable house settlement and its runtime handler are not implemented. '
                    .'The bank patch alone does not enable auctions. No bids or money movements are available.';
        } catch (InvalidArgumentException $exception) {
            $description = $exception->getMessage();
        }

        return Section::make('Houses')->schema([
            Text::make('Public module: '.($this->configuration->enabled() ? 'Enabled' : 'Disabled')),
            Text::make('Scheduled synchronization: '.(config('game-houses.sync_enabled') ? 'Enabled' : 'Disabled')),
            Text::make($description),
        ]);
    }
}
