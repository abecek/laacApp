<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Models\GameHouse\GameHouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

final readonly class HouseQueries
{
    public function __construct(private HouseConfiguration $configuration, private HousePrice $prices) {}

    /** Display native reference pricing separately from rent and future auction offers. */
    public function purchasePrice(GameHouse $house): string
    {
        return $this->prices->label($house);
    }

    /** @return Builder<GameHouse> */
    public function current(): Builder
    {
        return GameHouse::query()->where($this->configuration->scope())->whereNull('source_missing_at');
    }

    /**
     * Never interpolate sorting identifiers or use user-entered LIKE wildcards.
     *
     * @return LengthAwarePaginator<int, GameHouse>
     *
     * @throws QueryException If the local read model cannot be queried.
     */
    public function page(string $search, string $town, string $type, string $state, string $sort,
        int $perPage, int $page): LengthAwarePaginator
    {
        $query = $this->current();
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
            'free' => $query->whereNull('owner_id')->where('native_bid_end', 0),
            'owned' => $query->whereNotNull('owner_id'),
            'auction' => $query->whereNull('owner_id')->where('native_bid_end', '>', now()->timestamp),
            default => null,
        };
        [$column, $direction] = match ($sort) {
            'size_asc' => ['size', 'asc'], 'size_desc' => ['size', 'desc'],
            'rent_asc' => ['rent', 'asc'], 'rent_desc' => ['rent', 'desc'],
            default => ['name', 'asc'],
        };

        $priceSort = in_array($sort, ['price_asc', 'price_desc'], true);
        if ($priceSort) {
            $this->orderByPrice($query, $sort === 'price_desc' ? 'desc' : 'asc');
        }
        if (! $priceSort) {
            $query->orderBy($column, $direction);
        }

        return $query->orderBy('id')
            ->paginate(max(1, min(100, $perPage)), ['*'], 'page', max(1, min(100000, $page)));
    }

    /**
     * Current source towns only; duplicate display names do not merge different IDs.
     *
     * @return array<string, string>
     *
     * @throws QueryException If the local catalog cannot be read.
     */
    public function towns(): array
    {
        $towns = [];
        foreach ($this->current()->select('town_id', 'town_name')->distinct()->orderBy('town_id')->get() as $house) {
            $towns[$house->town_id] = $this->town($house);
        }

        return $towns;
    }

    public function town(GameHouse $house): string
    {
        return $house->town_name ?? $this->configuration->townName($house->town_id)
            ?? __('Town #:id', ['id' => $house->town_id]);
    }

    public function type(GameHouse $house): string
    {
        return ($house->source_type ?? $house->local_type) === 'guild_house' ? __('Guild house') : __('House');
    }

    public function state(GameHouse $house): string
    {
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
        try {
            $rate = $this->configuration->mode() === 'read' ? $this->configuration->nativePricePerSqm() : null;
        } catch (InvalidArgumentException) {
            return;
        }
        if ($rate === null) {
            return;
        }

        // A shared positive rate preserves area order; zero makes all valid prices equal. Avoid SQL overflow.
        $maximumSize = $rate > 0 ? intdiv(PHP_INT_MAX, $rate) : PHP_INT_MAX;
        $value = $rate === 0 ? '0' : 'size';
        $expression = "CASE WHEN size > 0 AND size <= ? THEN $value ELSE NULL END";
        $query->orderByRaw("($expression) IS NULL", [$maximumSize])
            ->orderByRaw("$expression $direction", [$maximumSize]);
    }
}
