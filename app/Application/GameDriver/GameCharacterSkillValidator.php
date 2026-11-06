<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Data\GameCharacterSkillData;

final class GameCharacterSkillValidator
{
    /** Null means unobserved; no minimum of ten is imposed on actual values. */
    public function valid(?array $skills): bool
    {
        if ($skills === null) {
            return true;
        }
        if (! array_is_list($skills) || count($skills) > 100) {
            return false;
        }
        $keys = [];
        foreach ($skills as $skill) {
            if (! $skill instanceof GameCharacterSkillData
                || ! $this->validSkill($skill) || isset($keys[$skill->key])) {
                return false;
            }
            $keys[$skill->key] = true;
        }

        return true;
    }

    private function validSkill(GameCharacterSkillData $skill): bool
    {
        return $skill->key !== 'level' && preg_match('/^[a-z][a-z0-9_]{0,63}$/', $skill->key) === 1
            && $skill->value >= 0 && $skill->value <= 4_294_967_295
            && ($skill->progress === null || preg_match('/^(0|[1-9][0-9]{0,38})$/', $skill->progress) === 1);
    }
}
