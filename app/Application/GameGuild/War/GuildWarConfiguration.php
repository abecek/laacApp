<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Domain\GameGuild\GuildWarScoring;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") Laravel's validation exception factory only. */
final class GuildWarConfiguration
{
    /**
     * Strict preset parsing prevents a malformed deployment from silently enabling arbitrary war conditions.
     *
     * @return list<int>
     *
     * @throws InvalidArgumentException If preset configuration is empty or malformed.
     */
    public function presets(string $key): array
    {
        $raw = explode(',', (string) config('game-guild-wars.'.$key));
        $values = [];
        foreach ($raw as $item) {
            $number = filter_var(trim($item), FILTER_VALIDATE_INT);
            if (! is_int($number) || $number < 1 || $number > 100000 || count($raw) > 20) {
                throw new InvalidArgumentException('Invalid guild war presets: '.$key);
            }
            $values[] = $number;
        }

        return array_values(array_unique($values));
    }

    /** @throws InvalidArgumentException If a bounded operator setting is invalid. */
    public function number(string $key, int $minimum = 0): int
    {
        $number = filter_var(config('game-guild-wars.'.$key), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => $minimum, 'max_range' => 525600]]);
        if (! is_int($number)) {
            throw new InvalidArgumentException('Invalid guild war setting: '.$key);
        }

        return $number;
    }

    /**
     * Freeze the complete rules at declaration; later configuration edits cannot rewrite existing consent.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException If operator defaults, presets or surrender policy are invalid.
     * @throws ValidationException If submitted conditions are not available presets.
     */
    public function terms(int $days, int $frags): array
    {
        $sides = config('game-guild-wars.surrender_sides');
        if (! in_array($sides, ['both', 'aggressor', 'defender'], true)) {
            throw new InvalidArgumentException('Invalid guild war surrender policy.');
        }
        foreach (['duration_days', 'frag_limits'] as $key) {
            $default = $key === 'duration_days' ? 'default_duration_days' : 'default_frag_limit';
            if (! in_array($this->number($default, 1), $this->presets($key), true)) {
                throw new InvalidArgumentException('Guild war default must be an available preset.');
            }
        }
        if (! in_array($days, $this->presets('duration_days'), true)
            || ! in_array($frags, $this->presets('frag_limits'), true)) {
            throw ValidationException::withMessages(['war' => __('Choose an available war preset.')]);
        }

        return ['duration_days' => $days, 'frag_limit' => $frags,
            'notice_minutes' => $this->number('unilateral_notice_minutes'),
            'proposal_ttl_hours' => $this->number('proposal_ttl_hours', 1),
            'peace_ttl_hours' => $this->number('peace_ttl_hours', 1),
            'surrender_after_days' => $this->number('surrender_after_days'),
            'surrender_sides' => $sides, 'scoring_policy' => GuildWarScoring::VERSION, 'stake' => ['type' => 'none']];
    }
}
