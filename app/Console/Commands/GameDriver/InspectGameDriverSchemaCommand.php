<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\InspectActiveGameDriverSchema;
use Illuminate\Console\Command;

final class InspectGameDriverSchemaCommand extends Command
{
    protected $signature = 'game:driver:schema-check';

    protected $description = 'Validate the game schema through the active driver without modifying it.';

    public function handle(InspectActiveGameDriverSchema $inspector): int
    {
        try {
            $result = $inspector->inspect();
        } catch (GameDriverOperationException $exception) {
            $this->components->error($exception->getMessage());
            $this->line('Failure category: '.$exception->failureCategory->value);

            return self::FAILURE;
        }

        $this->table(['Check', 'Result'], [
            ['Schema', $result->compatible ? 'compatible' : 'incompatible'],
            ['Profile', $result->profile],
            ['Fingerprint', $result->fingerprint ?? 'not provided'],
            ['Issues', $result->issueCodes === [] ? 'none' : implode(', ', $result->issueCodes)],
        ]);

        return $result->compatible ? self::SUCCESS : self::FAILURE;
    }
}
