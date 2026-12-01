<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameHouse\HouseConfiguration;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class HouseSaleListingLimit
{
    public function __construct(
        private HouseConfiguration $configuration,
        private DatabaseManager $database,
    ) {}

    /**
     * Report the earliest time another listing can pass all applicable quotas.
     *
     * @throws QueryException|InvalidArgumentException If listing history or its limits cannot be read.
     */
    public function getAvailableAt(string $accountId, ?string $guildId): ?CarbonImmutable
    {
        return $this->getLockoutEnd($this->getSubjects($accountId, $guildId), false);
    }

    /**
     * Serialize creation by account and guild inside the transaction that saves the new listing.
     *
     * @throws HouseAuctionException If a listing limit is reached.
     * @throws QueryException|InvalidArgumentException If the admission lock or listing history is unavailable.
     */
    public function assertAvailable(string $accountId, ?string $guildId): void
    {
        $subjects = $this->getSubjects($accountId, $guildId);
        $scope = $this->configuration->getScope();
        $locks = $this->database->connection('app')->table('house_sale_publication_locks');
        foreach ($subjects as $field => $id) {
            $legacyField = $field === 'listing_account_id' ? 'seller_account_id' : $field;
            $lockId = hash('sha256', implode(':', [...array_values($scope), $legacyField, $id]));
            $locks->insertOrIgnore(['subject' => $lockId]);
            (clone $locks)->where('subject', $lockId)->lockForUpdate()->first();
        }
        if ($this->getLockoutEnd($subjects, true) !== null) {
            throw new HouseAuctionException('The house sale publication limit has been reached. Try again later.');
        }
    }

    /** @return array<string, string> */
    private function getSubjects(string $accountId, ?string $guildId): array
    {
        return $guildId === null
            ? ['listing_account_id' => $accountId]
            : ['listing_account_id' => $accountId, 'seller_guild_id' => $guildId];
    }

    /**
     * Find the expiring listing for each quota. A locking read sees commits made while waiting for the subject lock.
     *
     * @param  array<string, string>  $subjects
     *
     * @throws QueryException|InvalidArgumentException If listing history or limits cannot be read.
     */
    private function getLockoutEnd(array $subjects, bool $lock): ?CarbonImmutable
    {
        $scopedHouses = GameHouse::query()->where($this->configuration->getScope())->select('id');
        $cutoff = now()->subHour();
        $availableAt = null;
        foreach ($subjects as $field => $id) {
            $key = $field === 'listing_account_id' ? 'publications_per_hour' : 'guild_publications_per_hour';
            $limit = $this->configuration->getIntegerConfigValue('sales.'.$key, 1000);
            $query = HouseAuction::query()
                ->whereIn('house_id', $scopedHouses)
                ->where('market', 'resale')
                ->where(fn (Builder $listing) => $listing->whereNull('listing_fee')
                    ->orWhereNotNull('published_at')->orWhere('state', '!=', 'cancelled'))
                ->where($field, $id)
                ->where('created_at', '>', $cutoff)
                ->orderByDesc('created_at')
                ->offset($limit - 1);
            $createdAt = $query->lock($lock ? true : null)->value('created_at');
            if ($createdAt !== null) {
                $candidate = $createdAt->toImmutable()->addHour();
                $availableAt = $availableAt === null ? $candidate : $availableAt->max($candidate);
            }
        }

        return $availableAt;
    }
}
