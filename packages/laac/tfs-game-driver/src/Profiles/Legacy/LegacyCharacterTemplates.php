<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use Illuminate\Database\Connection;
use Laac\TfsGameDriver\TfsCharacterTemplates;
use RuntimeException;

final readonly class LegacyCharacterTemplates extends TfsCharacterTemplates
{
    public function __construct(array $settings, private int $world)
    {
        parent::__construct($settings);
    }

    /** @SuppressWarnings("PHPMD.BooleanArgumentFlag") Preserve the parent's explicit diagnostic/read lock mode. */
    public function load(Connection $connection, string $key, bool $lockSample = true): array
    {
        $definition = parent::load($connection, $key, $lockSample);
        if ($this->mode() === 'database') {
            foreach ($definition['storage'] as $storageKey => $value) {
                $number = filter_var($value, FILTER_VALIDATE_INT);
                if ($number === false) {
                    throw new RuntimeException('The selected starter storage must contain an integer.');
                }
                $definition['storage'][$storageKey] = $number;
            }
        }

        return $definition;
    }

    protected function sampleValues(Connection $connection, object $sample): array
    {
        if ((int) $sample->world_id !== $this->world || (int) $sample->deleted !== 0) {
            throw new RuntimeException('Starter sample is unavailable in the configured world.');
        }
        $values = (array) $sample;
        $values['stamina'] = intdiv((int) $sample->stamina, LegacyCharacterCreationStorage::MILLISECONDS_PER_MINUTE);
        $skills = $connection->table('player_skills')->where('player_id', $sample->id)
            ->whereBetween('skillid', [0, 6])->get();
        if ($skills->count() !== count(LegacyBulkReader::SKILLS)) {
            throw new RuntimeException('Starter sample skills are incomplete.');
        }
        foreach ($skills as $row) {
            $name = 'skill_'.LegacyBulkReader::SKILLS[(int) $row->skillid];
            $values[$name] = (int) $row->value;
            $values[$name.'_tries'] = (string) $row->count;
        }

        return $values;
    }
}
