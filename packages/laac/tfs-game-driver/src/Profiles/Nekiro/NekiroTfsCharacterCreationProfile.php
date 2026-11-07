<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laac\TfsGameDriver\Contracts\TfsCharacterCreationProfileInterface;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class NekiroTfsCharacterCreationProfile implements TfsCharacterCreationProfileInterface
{
    public function defaults(): array
    {
        $values = ['level' => 1, 'vocation' => 0, 'experience' => '0', 'health' => 150, 'healthmax' => 150,
            'mana' => 0, 'manamax' => 0, 'maglevel' => 0, 'manaspent' => '0', 'soul' => 100, 'cap' => 400,
            'lookbody' => 0, 'lookfeet' => 0, 'lookhead' => 0, 'looklegs' => 0, 'lookaddons' => 0,
            'direction' => 2, 'stamina' => 2520];
        foreach (['fist', 'club', 'sword', 'axe', 'dist', 'shielding', 'fishing'] as $skill) {
            $values['skill_'.$skill] = 10;
            $values['skill_'.$skill.'_tries'] = '0';
        }

        return $values;
    }

    /**
     * Explicit fields prevent copying staff groups, guilds, money, penalties, or login history from a sample.
     *
     * @throws ValidationException If the configured starting values cannot represent a safe Nekiro character.
     */
    public function playerValues(array $values, int $sex): array
    {
        $allowed = [...array_keys($this->defaults()), 'town_id', 'posx', 'posy', 'posz', 'looktype'];
        $values = array_intersect_key($values, array_flip($allowed)) + $this->defaults();
        $looktype = (int) ($values['looktype'] ?? 0);
        $values['looktype'] = in_array($looktype, [0, 128, 136], true) ? ($sex === 1 ? 128 : 136) : $looktype;
        $rules = array_fill_keys(array_keys($values), ['required', 'integer', 'min:0', 'max:2147483647']);
        foreach (['experience', 'manaspent', 'skill_fist_tries', 'skill_club_tries', 'skill_sword_tries',
            'skill_axe_tries', 'skill_dist_tries', 'skill_shielding_tries', 'skill_fishing_tries'] as $key) {
            $rules[$key] = ['required', 'regex:/^[0-9]{1,18}$/D'];
        }
        foreach (['town_id', 'level', 'healthmax', 'health'] as $key) {
            $rules[$key] = ['required', 'integer', 'min:1', 'max:2147483647'];
        }
        foreach (['posx', 'posy'] as $key) {
            $rules[$key] = ['required', 'integer', 'between:0,65535'];
        }
        $rules['posz'] = ['required', 'integer', 'between:0,15'];
        Validator::make($values, $rules)->validate();
        $values['sex'] = $sex;

        return $values;
    }
}
