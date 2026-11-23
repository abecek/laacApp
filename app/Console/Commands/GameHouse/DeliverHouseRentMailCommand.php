<?php

declare(strict_types=1);

namespace App\Console\Commands\GameHouse;

use App\Application\GameHouse\Rent\DeliverHouseRentMail;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Throwable;

final class DeliverHouseRentMailCommand extends Command
{
    protected $signature = 'game:houses:deliver-rent-mail';

    protected $description = 'Deliver committed house rent review and repossession notices';

    /**
     * Drain the durable rent mail outbox.
     *
     * @throws QueryException If the outbox cannot be read or another attempt cannot be scheduled.
     * @throws Throwable If an outbox retrieval listener or error reporter fails.
     */
    public function handle(DeliverHouseRentMail $delivery): int
    {
        $delivery->run();

        return self::SUCCESS;
    }
}
