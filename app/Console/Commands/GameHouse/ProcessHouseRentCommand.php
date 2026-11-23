<?php

declare(strict_types=1);

namespace App\Console\Commands\GameHouse;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\Rent\AdvanceHousePossession;
use App\Application\GameHouse\Rent\AdvanceHouseRent;
use App\Application\GameHouse\Rent\SendHouseRentWarnings;
use App\Domain\GameBridge\GameBridgeException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use Throwable;

final class ProcessHouseRentCommand extends Command
{
    protected $signature = 'game:houses:process-rent';

    protected $description = 'Process due LAAC house rent and reconcile rent attempts';

    /**
     * Run the scheduled rent, warning, and possession workflows.
     *
     * @throws GameDriverOperationException If the configured game driver cannot initialize.
     * @throws InvalidArgumentException If the rent or source configuration is invalid.
     * @throws QueryException|JsonEncodingException If rent or notification state cannot be persisted.
     * @throws JsonException If a game command cannot be encoded.
     * @throws ModelNotFoundException If a pending house or command disappears.
     * @throws PDOException If an application database transaction cannot begin, commit, or roll back.
     * @throws Throwable If a model lifecycle listener or a notification after-commit callback fails.
     */
    public function handle(
        AdvanceHouseRent $rent,
        AdvanceHousePossession $possession,
        SendHouseRentWarnings $warnings,
    ): int {
        try {
            $rent->run();
        } catch (GameBridgeException $exception) {
            $this->warn($exception->getMessage());
        }

        $warnings->run();
        $possession->run();

        return self::SUCCESS;
    }
}
