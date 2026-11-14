<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildRecruitmentRequest;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class GuildCharacterReservations
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * Called inside the intent transaction; the unique key serializes different guilds acting on the same target.
     * Also respect processing admissions created before this reservation table existed.
     *
     * @throws GuildActionRejectedException If a competing or legacy unresolved operation owns the target.
     * @throws QueryException If reading old intents or reserving the character fails for another reason.
     */
    public function acquire(GameCharacter $character, string $operationId): void
    {
        $this->assertAvailable($character);
        $scope = $character->only(['server_key', 'driver_key', 'driver_profile']);
        try {
            $this->database->connection('app')->table('guild_character_reservations')->insert([
                ...$scope, 'character_id' => $character->external_character_id, 'bridge_operation_id' => $operationId,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new GuildActionRejectedException('A guild operation is already in progress for this character.');
        }
    }

    /**
     * New grants must not appear between source acceptance and atomic local retirement of their siblings.
     *
     * @throws GuildActionRejectedException If a reserved or legacy processing operation owns this target.
     * @throws QueryException If current reservations cannot be read.
     */
    public function assertAvailable(GameCharacter $character): void
    {
        $scope = $character->only(['server_key', 'driver_key', 'driver_profile']);
        if ($this->blockedCharacterIds($scope, [$character->external_character_id]) !== []) {
            throw new GuildActionRejectedException('A guild operation is already in progress for this character.');
        }
    }

    /**
     * Batch the same unresolved-operation guards for roster presentation and mutation authorization.
     * Reservations remain blocking until confirmed finalization, even after command expiry or source success.
     *
     * @param  array<string, mixed>  $scope
     * @param  list<string>  $characterIds
     * @return list<string>
     *
     * @throws QueryException If reservations or processing admissions cannot be read.
     */
    public function blockedCharacterIds(array $scope, array $characterIds): array
    {
        if ($characterIds === []) {
            return [];
        }
        $reserved = $this->database->connection('app')->table('guild_character_reservations')
            ->where($scope)->whereIn('character_id', $characterIds)->pluck('character_id');
        $admissions = GuildRecruitmentRequest::query()->whereIn('character_id', $characterIds)
            ->where('state', 'processing')->whereIn('guild_id', GameGuild::query()->where($scope)->select('id'))
            ->pluck('character_id');

        return $reserved->merge($admissions)->map(fn ($id): string => (string) $id)->unique()->values()->all();
    }

    /** @throws QueryException If releasing a confirmed terminal operation's reservation fails. */
    public function release(string $operationId): void
    {
        $this->database->connection('app')->table('guild_character_reservations')
            ->where('bridge_operation_id', $operationId)->delete();
    }
}
