<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameHouse\ReadHouseOwnership;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HousePossessionCase;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use JsonException;
use Throwable;

final readonly class AdvanceGuildHousePremium
{
    public const string REASON = 'guild_premium';

    public const array OPEN_STATES = ['informational', 'review', 'pending'];

    public function __construct(
        private HouseRentConfiguration $configuration,
        private ReadHouseOwnership $ownership,
        private NotifyHousePremiumExpiry $notices,
    ) {}

    /** Bind a premium case to the current guild, leader and source ownership revision. */
    public static function key(GameHouse $house, string $guildId, string $leaderId): string
    {
        return 'guild:'.$guildId.':'.$leaderId.':'.$house->ownership_revision;
    }

    /**
     * Advance only confirmed source observations under the house lock.
     *
     * @throws InvalidArgumentException If a premium grace period or reminder interval is invalid.
     * @throws JsonException If the premium notice payload cannot be encoded.
     * @throws QueryException If the guild or its premium case cannot be read or updated.
     * @throws Throwable If a model lifecycle listener or a notification dispatch hook fails.
     */
    public function run(GameHouse $house, GameCharacter $leader, ?int $expiry): void
    {
        $guild = $this->ownership->getOwningGuild($house);
        if ($guild === null || $guild->leader_id !== $leader->external_character_id) {
            return;
        }
        $key = self::key($house, $guild->external_id, $leader->external_character_id);
        $cases = $house->possessionCases()->where('reason', self::REASON);
        $this->resolveOutdatedCases($cases, $key, $expiry);
        if ($expiry === null || (clone $cases)->where('state', 'pending')->exists()) {
            return;
        }

        $case = $this->getOrRestartCase($cases, $key, $expiry);
        if ($case->state !== 'informational') {
            return;
        }
        if ($case->protected_until <= time()) {
            $case->update(['state' => 'review']);
        }
        $this->notices->queue($house, $case, $leader, null, $guild);
    }

    /**
     * Close expired evidence while preserving administrator decisions already recorded.
     *
     * @param  HasMany<HousePossessionCase, GameHouse>  $cases
     *
     * @throws QueryException If the previous cases cannot be closed.
     */
    private function resolveOutdatedCases(HasMany $cases, string $key, ?int $expiry): void
    {
        $outdated = (clone $cases)->whereIn('state', ['informational', 'review']);
        if ($expiry !== null) {
            $outdated->where(fn ($query) => $query->where('ownership_key', '<>', $key)
                ->orWhere('event_at', '<>', $expiry));
        }
        $closed = ['state' => 'resolved'];
        if (! $this->configuration->isOwnershipPremiumRequired()) {
            $closed['result_code'] = HousePossessionCase::PREMIUM_DISABLED;
        }
        $outdated->update($closed);
    }

    /**
     * Give automatically closed cases a new protection window for the confirmed expiry.
     *
     * @param  HasMany<HousePossessionCase, GameHouse>  $cases
     *
     * @throws InvalidArgumentException If the premium grace period is invalid.
     * @throws QueryException If the case cannot be read or updated.
     * @throws Throwable If a model lifecycle listener fails.
     */
    private function getOrRestartCase(HasMany $cases, string $key, int $expiry): HousePossessionCase
    {
        $deadline = time() + $this->configuration->getSeconds('premium_grace');
        $case = $cases->firstOrCreate([
            'ownership_key' => $key, 'event_at' => $expiry, 'reason' => self::REASON,
        ], [
            'protected_until' => $deadline,
            'state' => 'informational',
        ]);
        // Legacy records closed while the requirement was off have no result code.
        if ($case->state === 'resolved'
            && in_array($case->result_code, [null, HousePossessionCase::PREMIUM_DISABLED], true)) {
            $case->update([
                'state' => 'informational',
                'protected_until' => $deadline,
                'next_premium_notice_at' => null,
                'result_code' => null,
            ]);
        }

        return $case;
    }
}
