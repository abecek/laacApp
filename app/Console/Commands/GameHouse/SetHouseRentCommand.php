<?php

declare(strict_types=1);

namespace App\Console\Commands\GameHouse;

use App\Application\GameHouse\Rent\SetHouseRent;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use RuntimeException;
use Throwable;

final class SetHouseRentCommand extends Command
{
    protected $signature = 'game:houses:set-rent {rate : Gold per sqm per period}
        {--town= : Source town ID} {--f|force : Overwrite existing overrides} {--dry-run : Preview changes}';

    protected $description = 'Assign LAAC rent overrides to current houses according to their floor area';

    /**
     * Validate the CLI arguments and report the result of the bulk rent assignment.
     *
     * @throws InvalidArgumentException If the source scope or database configuration is invalid.
     * @throws QueryException If houses or audit records cannot be read or persisted.
     * @throws JsonException If the audit data cannot be encoded.
     * @throws PDOException If a house transaction cannot begin, commit or roll back.
     * @throws RuntimeException If the paginated result is missing its house ID.
     * @throws Throwable If a model or transaction lifecycle callback fails.
     */
    public function handle(SetHouseRent $service): int
    {
        $town = $this->option('town');
        if ($town !== null && (! is_string($town) || ! preg_match('/^[1-9][0-9]{0,19}$/D', $town))) {
            $this->error('Enter a valid source town ID.');

            return self::INVALID;
        }
        try {
            $rate = $service->parseAmount($this->argument('rate'));
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }
        $result = $service->assign($rate, $town, (bool) $this->option('force'), (bool) $this->option('dry-run'));
        $label = $this->option('dry-run') ? 'Would change' : 'Changed';
        $this->line(sprintf('%s: %d. Skipped: %d. Invalid area or amount: %d.',
            $label, $result['changed'], $result['skipped'], $result['invalid']));

        return self::SUCCESS;
    }
}
