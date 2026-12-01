<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameHouse\Auctions\HouseAuctionLabels;
use App\Models\GameHouse\GameHouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class HouseQueries
{
    public function __construct(
        private HouseConfiguration $configuration,
        private HousePrice $prices,
    ) {}

    /** Display native reference pricing separately from rent and future auction offers. */
    public function getPurchasePrice(GameHouse $house): string
    {
        return $this->prices->getLabel($house);
    }

    /** Calculate unit rent when the house has a known floor area. */
    public function calculateRentPerSqm(GameHouse $house): ?float
    {
        return $house->size > 0 ? $house->getEffectiveRent() / $house->size : null;
    }

    /** @return Builder<GameHouse> */
    public function getCurrentQuery(): Builder
    {
        return GameHouse::query()
            ->with('activeAuction')
            ->where($this->configuration->getScope())
            ->whereNull('source_missing_at');
    }

    /**
     * Never interpolate sorting identifiers or use user-entered LIKE wildcards.
     *
     * @return LengthAwarePaginator<int, GameHouse>
     *
     * @throws QueryException If the local read model cannot be queried.
     */
    public function getPage(
        string $search,
        string $town,
        string $type,
        string $state,
        string $sort,
        int $perPage,
        int $page,
    ): LengthAwarePaginator {
        $query = $this->getCurrentQuery();
        $search = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_substr(trim($search), 0, 64));
        if ($search !== '') {
            $query->whereRaw("name LIKE ? ESCAPE '!'", ['%'.$search.'%']);
        }
        if (preg_match('/^(0|[1-9][0-9]{0,19})$/D', $town)) {
            $query->where('town_id', $town);
        }
        if (in_array($type, ['house', 'guild_house'], true)) {
            $query->whereRaw('COALESCE(source_type, local_type) = ?', [$type]);
        }
        match ($state) {
            'free' => $query->whereNull('owner_id')
                ->where('market_held', false)
                ->where('native_bid_end', 0)
                ->whereDoesntHave('activeAuction'),
            'owned' => $query->whereNotNull('owner_id'),
            'auction' => $query->where('market_held', false)->where(function (Builder $auctions): void {
                $auctions->where('native_bid_end', '>', now()->timestamp)
                    ->orWhereHas(
                        'activeAuction',
                        fn (Builder $active) => $active->where(
                            fn (Builder $visible) => $visible->where('market', 'primary')->orWhereNotNull('published_at')
                        )->whereIn(
                            'state',
                            [
                                'open',
                                'settling',
                                'refunding',
                                'awaiting_bid',
                                'attention',
                            ]
                        )
                    );
            }),
            default => null,
        };
        match ($sort) {
            'size_asc' => $query->orderBy('size'),
            'size_desc' => $query->orderByDesc('size'),
            'rent_asc' => $this->orderByRent($query, 'asc'),
            'rent_desc' => $this->orderByRent($query, 'desc'),
            'price_asc' => $this->orderByPrice($query, 'asc'),
            'price_desc' => $this->orderByPrice($query, 'desc'),
            default => $query->orderBy('name'),
        };

        return $query->orderBy('id')
            ->paginate(max(1, min(100, $perPage)), ['*'], 'page', max(1, min(100000, $page)));
    }

    /**
     * Apply inclusive admin size bounds; malformed values fail closed rather than silently dropping the filter.
     *
     * @param  Builder<GameHouse>  $query
     * @return Builder<GameHouse>
     */
    public function inSizeRange(Builder $query, mixed $minimum, mixed $maximum): Builder
    {
        foreach (['>=' => $minimum, '<=' => $maximum] as $operator => $bound) {
            if ($bound === null || $bound === '') {
                continue;
            }
            $number = is_int($bound) || is_string($bound)
                ? filter_var($bound, FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 0, 'max_range' => 4_294_967_295]]) : false;
            if ($number === false) {
                return $query->whereRaw('1 = 0');
            }
            $query->where('game_houses.size', $operator, $number);
        }

        return $query;
    }

    /**
     * Current source towns only; duplicate display names do not merge different IDs.
     *
     * @return array<string, string>
     *
     * @throws QueryException If the local catalog cannot be read.
     */
    public function getTowns(): array
    {
        $towns = [];
        $houses = $this->getCurrentQuery()
            ->select('town_id', 'town_name')
            ->distinct()
            ->orderBy('town_id')
            ->get();
        foreach ($houses as $house) {
            $towns[$house->town_id] = $this->getTown($house);
        }

        return $towns;
    }

    public function getTown(GameHouse $house): string
    {
        return $house->town_name ?? $this->configuration->getTownName($house->town_id)
            ?? __('Town #:id', ['id' => $house->town_id]);
    }

    /**
     * Sort the same native or fallback town label shown on the grid before pagination.
     *
     * @param  Builder<GameHouse>  $query
     * @return Builder<GameHouse>
     */
    public function orderByTown(Builder $query, string $direction): Builder
    {
        $cases = [];
        $bindings = [];
        foreach ($this->configuration->getTownNames() as $townId => $label) {
            $cases[] = 'WHEN ? THEN ?';
            array_push($bindings, (string) $townId, $label);
        }
        $default = "REPLACE(?, ':id', game_houses.town_id)";
        $label = $cases === [] ? $default : 'CASE game_houses.town_id '.implode(' ', $cases).' ELSE '.$default.' END';
        $bindings[] = __('Town #:id');
        $order = $direction === 'desc' ? 'desc' : 'asc';

        return $query->orderByRaw('COALESCE(game_houses.town_name, '.$label.') '.$order, $bindings);
    }

    /**
     * @param  Builder<GameHouse>  $query
     * @return Builder<GameHouse>
     */
    public function orderByRent(Builder $query, string $direction): Builder
    {
        return $query->orderByRaw('COALESCE(game_houses.rent_override, game_houses.rent) '
            .($direction === 'desc' ? 'desc' : 'asc'));
    }

    public function getType(GameHouse $house): string
    {
        return ($house->source_type ?? $house->local_type) === 'guild_house' ? __('Guild house') : __('House');
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") Pure presentation mapper. */
    public function getState(GameHouse $house): string
    {
        if ($house->market_held) {
            return __('Administrator verification required');
        }
        $auction = $house->activeAuction;
        if ($auction !== null && $auction->isVisibleOnMarket()) {
            return $auction->state === 'open' ? __('Open auction') : __(HouseAuctionLabels::state($auction->state));
        }
        if ($house->owner_id !== null) {
            return __('Occupied');
        }

        if ($house->native_bid_end > 0) {
            return $house->native_bid_end > now()->timestamp ? __('Open auction') : __('Awaiting auction settlement');
        }

        return __('Available');
    }

    /**
     * Sort native reference prices before pagination, keeping unknown prices last in either direction.
     *
     * @param  Builder<GameHouse>  $query
     */
    private function orderByPrice(Builder $query, string $direction): void
    {
        $this->prices->sort($query, $direction);
    }
}
