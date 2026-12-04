<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameGuild\Contracts\GameGuildRecruitmentEligibilityInterface;
use App\Application\GameGuild\Data\GuildRecruitmentRequirementsData;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use InvalidArgumentException;
use PDOException;
use Throwable;

final readonly class VerifyGuildRecruitmentRequirements
{
    public function __construct(private ResolveActiveGameDriver $drivers) {}

    /**
     * Fail closed on unavailable source verification; caller has not saved a recruitment grant yet.
     *
     * @throws GuildActionRejectedException If requirements fail or the source/profile cannot verify them.
     * @throws Throwable If the error-reporting extension itself propagates a failure.
     */
    public function verify(GameGuild $guild, GameCharacter $character): void
    {
        try {
            $driver = $this->drivers->resolve();
            if (! $driver instanceof GameGuildRecruitmentEligibilityInterface) {
                throw new GuildActionRejectedException('Guild recruitment requirements cannot currently be verified.');
            }
            $driver->assertGuildRecruitmentEligible(new GuildRecruitmentRequirementsData(
                $character->external_character_id, $character->external_account_id,
                (int) $guild->minimum_level, (bool) $guild->premium_required,
            ));
        } catch (GameDriverOperationException|PDOException|InvalidArgumentException $exception) {
            report($exception);
            throw new GuildActionRejectedException('Guild recruitment requirements cannot currently be verified.',
                previous: $exception);
        }
    }
}
