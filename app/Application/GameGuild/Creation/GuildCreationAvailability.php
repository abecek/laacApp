<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Creation;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\Contracts\GameGuildCreatorInterface;
use App\Application\GameGuild\Data\GuildCreationData;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use PDOException;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class GuildCreationAvailability
{
    public function __construct(
        private GuildConfiguration $configuration,
        private ResolveActiveGameDriver $drivers,
        private RequestRuntimeGuildCreation $runtime,
    ) {}

    /**
     * Preview eligible owned characters without creating intents or consuming creation attempts.
     * The caller supplies lifecycle-filtered characters from GuildActorAccess; the source rechecks on submission.
     *
     * @param  Collection<int, GameCharacter>  $characters
     *
     * @throws QueryException If local membership or creation-journal observations cannot be read.
     * @throws InvalidArgumentException If operator requirements or source scope are malformed.
     */
    public function reason(User $user, Collection $characters): ?string
    {
        $accountReason = $this->accountReason($user);
        if ($accountReason !== null) {
            return __($accountReason);
        }
        $available = $this->withoutGuild($characters);
        if ($available->isEmpty()) {
            return __('You have no available characters without a guild.');
        }
        $minimum = $this->configuration->number('minimum_level');
        $candidates = $available->filter(fn (GameCharacter $character): bool => $character->level >= $minimum);
        if ($candidates->isEmpty()) {
            return __('You need a character without a guild at level :level or higher.', ['level' => $minimum]);
        }

        return $this->previewReason($candidates, $minimum);
    }

    /**
     * Share scoped membership filtering between the founder picker and account creation availability.
     * Source creation must still recheck membership because the local projection may lag behind TFS.
     *
     * @param  Collection<int, GameCharacter>  $characters
     * @return Collection<int, GameCharacter>
     *
     * @throws QueryException If current local memberships cannot be read.
     */
    public function withoutGuild(Collection $characters): Collection
    {
        $members = GameGuildMembership::query()
            ->where($this->configuration->scope())
            ->whereNull('source_missing_at')
            ->whereIn('character_id', $characters->pluck('external_character_id'))
            ->pluck('character_id')->all();

        return $characters->reject(
            fn (GameCharacter $character): bool => in_array($character->external_character_id, $members, true),
        );
    }

    /**
     * Share durable pending/cooldown rules with the locked creation transaction, not just button presentation.
     *
     * @throws QueryException If the scoped account journal cannot be read.
     * @throws InvalidArgumentException If configured cooldown bounds are invalid.
     */
    public function accountReason(User $user): ?string
    {
        $query = GuildOperation::query()->where($this->configuration->scope())->where('user_id', $user->id)
            ->where('action', 'create');
        if ((clone $query)->where(fn ($pending) => $pending->whereIn('state', ['prepared', 'unknown'])
            ->orWhere(fn ($publishing) => $publishing->where('state', 'game_committed')
                ->whereNotNull('payload->bridge_id')))->exists()) {
            return 'A guild creation is awaiting confirmation.';
        }
        $hours = $this->configuration->number('creation_cooldown_hours', 0, 8760);
        if ($query->whereIn('state', ['game_committed', 'confirmed'])
            ->where('created_at', '>', now()->subHours($hours))->exists()) {
            return 'The guild creation cooldown is still active.';
        }

        return null;
    }

    /** @param Collection<int, GameCharacter> $candidates */
    private function previewReason(Collection $candidates, int $minimum): ?string
    {
        try {
            $driver = $this->drivers->resolve();
            if (! $driver instanceof GameGuildCreatorInterface) {
                return __('The active game profile cannot create guilds.');
            }
            $runtime = $this->configuration->usesRuntime();
            $reason = $runtime ? $this->runtime->getUnavailableReason() : null;
            if ($reason !== null) {
                return __($reason);
            }
            $reasons = [];
            foreach ($candidates as $character) {
                try {
                    $driver->assertGuildCreationEligible(new GuildCreationData($character->external_account_id,
                        $character->external_character_id, '', time(), $minimum,
                        $this->configuration->enabled('premium_required'),
                        $this->configuration->number('minimum_character_age_days', 0, 36500),
                        $this->configuration->number('maximum_led_per_account'), $runtime));

                    return null;
                } catch (GuildActionRejectedException $exception) {
                    $reasons[] = __($exception->getMessage());
                }
            }

            return implode(' ', array_unique($reasons));
        } catch (GameDriverOperationException|PDOException|InvalidArgumentException $exception) {
            report($exception);

            return __('Guild creation requirements could not be checked. Try again later.');
        }
    }
}
