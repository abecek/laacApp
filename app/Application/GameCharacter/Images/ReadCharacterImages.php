<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Images;

use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameDriver\CharacterProfileImage;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;

final class ReadCharacterImages
{
    public function __construct(private readonly CharacterImageConfiguration $configuration) {}

    /**
     * Do not inherit images across account transfers or projection rows whose source identity has changed.
     *
     * @return Collection<string, CharacterProfileImage>
     *
     * @throws QueryException If the current image/ownership metadata cannot be read.
     */
    public function forCharacter(GameCharacter $character): Collection
    {
        if (! $this->configuration->enabled()) {
            return new Collection;
        }

        return CharacterProfileImage::query()->where('game_character_id', $character->id)
            ->where($character->only([
                'server_key', 'driver_key', 'driver_profile', 'external_character_id', 'external_account_id',
            ]))->whereExists(function ($query): void {
                $query->selectRaw('1')->from('user_game_account_links as image_owner');
                foreach (['server_key', 'driver_key', 'driver_profile', 'external_account_id', 'user_id'] as $key) {
                    $query->whereColumn('image_owner.'.$key, 'character_profile_images.'.$key);
                }
                $query->where('image_owner.status', GameAccountLinkStatus::Active->value);
            })->get()->keyBy('kind');
    }
}
