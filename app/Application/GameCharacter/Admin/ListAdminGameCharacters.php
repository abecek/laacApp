<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Admin;

use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;

final class ListAdminGameCharacters
{
    /**
     * Attach owner identity in one SQL query without dropping unlinked rows or matching unrelated source scopes.
     *
     * @return Builder<GameCharacter>
     */
    public function query(): Builder
    {
        $owner = $this->getOwnerQuery()->orderBy('user_game_account_links.id')->limit(1);

        return GameCharacter::query()->select('game_characters.*')
            ->selectSub((clone $owner)->select('users.id'), 'public_user_id')
            ->selectSub((clone $owner)->select('users.nickname'), 'public_user_nickname');
    }

    /**
     * Offer actual synchronized vocation labels without resolving a driver or loading character rows.
     *
     * @return array<string, string>
     *
     * @throws QueryException If local vocation labels cannot be read.
     */
    public function vocationOptions(): array
    {
        return GameCharacter::query()->whereNotNull('vocation_name')->where('vocation_name', '<>', '')
            ->distinct()->orderBy('vocation_name')->pluck('vocation_name', 'vocation_name')->all();
    }

    /**
     * Bound remote owner search; wildcard characters are literal and SQL input stays parameter-bound.
     *
     * @return array<int|string, string>
     *
     * @throws QueryException If local owners cannot be read.
     */
    public function searchOwners(string $search): array
    {
        $search = mb_substr(trim($search), 0, 100);
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
        $users = User::query()->where(function (Builder $query) use ($search, $escaped): void {
            $query->whereRaw("nickname LIKE ? ESCAPE '!'", ['%'.$escaped.'%']);
            if (ctype_digit($search)) {
                $query->orWhere('id', $search);
            }
        })->orderBy('nickname')->limit(50)->pluck('nickname', 'id')->all();

        return ['unlinked' => 'No linked user'] + $users;
    }

    /**
     * Resolve one selected option without preloading every public account.
     *
     * @throws QueryException If the selected local user cannot be read.
     */
    public function ownerLabel(mixed $owner): ?string
    {
        if ($owner === 'unlinked') {
            return 'No linked user';
        }
        $id = $this->ownerId($owner);

        return $id === null ? null : User::query()->whereKey($id)->value('nickname');
    }

    /**
     * Filter by the same complete ownership scope used for displayed labels.
     *
     * @param  Builder<GameCharacter>  $query
     * @return Builder<GameCharacter>
     */
    public function forOwner(Builder $query, mixed $owner): Builder
    {
        if ($owner === null || $owner === '') {
            return $query;
        }
        $owners = $this->getOwnerQuery()->selectRaw('1');
        if ($owner === 'unlinked') {
            return $query->whereNotExists($owners);
        }
        $id = $this->ownerId($owner);

        return $id === null ? $query->whereRaw('1 = 0') : $query->whereExists($owners->where('users.id', $id));
    }

    /**
     * Preserve level zero and fail closed on malformed/reversed/out-of-range bounds.
     *
     * @param  Builder<GameCharacter>  $query
     * @return Builder<GameCharacter>
     */
    public function inLevelRange(Builder $query, mixed $minimum, mixed $maximum): Builder
    {
        $bounds = [];
        foreach ([$minimum, $maximum] as $bound) {
            if ($bound === null || $bound === '') {
                $bounds[] = null;

                continue;
            }
            $number = (is_string($bound) || is_int($bound)) ? filter_var($bound, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0, 'max_range' => 4_294_967_295]]) : false;
            if ($number === false) {
                return $query->whereRaw('1 = 0');
            }
            $bounds[] = $number;
        }
        if ($bounds[0] !== null) {
            $query->where('game_characters.level', '>=', $bounds[0]);
        }
        if ($bounds[1] !== null) {
            $query->where('game_characters.level', '<=', $bounds[1]);
        }

        return $query;
    }

    /** @return Builder<UserGameAccountLink> Correlate on source scope, never on external account ID alone. */
    public function getOwnerQuery(): Builder
    {
        return UserGameAccountLink::query()->join('users', 'users.id', '=', 'user_game_account_links.user_id')
            ->whereColumn('user_game_account_links.server_key', 'game_characters.server_key')
            ->whereColumn('user_game_account_links.driver_key', 'game_characters.driver_key')
            ->whereColumn('user_game_account_links.driver_profile', 'game_characters.driver_profile')
            ->whereColumn('user_game_account_links.external_account_id', 'game_characters.external_account_id');
    }

    /** Normalize selected IDs without letting nested or arbitrary filter input become SQL identifiers. */
    private function ownerId(mixed $owner): ?int
    {
        $id = (is_string($owner) || is_int($owner))
            ? filter_var($owner, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        return $id === false ? null : $id;
    }
}
