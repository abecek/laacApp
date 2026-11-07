<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameCharacter\SynchronizeAccountCharacters;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use Illuminate\Console\Command;
use Throwable;

class SynchronizeAccountCharactersCommand extends Command
{
    protected $signature = 'game:sync:account-characters {user : LAAC user ID or comma-separated IDs}';

    protected $description = 'Refresh characters for compatible linked accounts without a global bulk sync';

    /** Validate the whole argument first, then isolate failures per account without stopping the remaining IDs. */
    public function handle(SynchronizeAccountCharacters $sync, GameDriverConfiguration $configuration): int
    {
        $userIds = $this->userIds((string) $this->argument('user'));
        if ($userIds === null) {
            $this->error('Provide positive LAAC user IDs separated by commas, for example: 17,20,25.');

            return self::INVALID;
        }
        $failed = false;
        foreach ($userIds as $userId) {
            $succeeded = $this->synchronizeUser($userId, $sync, $configuration);
            $failed = ! $succeeded || $failed;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<int>|null Unique IDs in input order, or null when any token is empty/invalid/out of range. */
    private function userIds(string $argument): ?array
    {
        $ids = [];
        foreach (explode(',', $argument) as $token) {
            $id = filter_var(trim($token), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                return null;
            }
            $ids[] = $id;
        }

        return array_values(array_unique($ids));
    }

    /** Keep source scope checks and the existing per-account atomic publication for each requested user. */
    private function synchronizeUser(int $userId, SynchronizeAccountCharacters $sync,
        GameDriverConfiguration $configuration): bool
    {
        try {
            $link = UserGameAccountLink::query()->where('user_id', $userId)
                ->where('server_key', $configuration->serverKey())
                ->where('driver_key', $configuration->activeDriverKey())
                ->where('driver_profile', $configuration->profile())
                ->where('status', GameAccountLinkStatus::Active)->first();
            if ($link === null) {
                $this->error("User [{$userId}]: No compatible active game account link exists.");

                return false;
            }
            $sync->synchronize($link);
        } catch (Throwable) {
            $this->error("User [{$userId}]: Account sync failed; the previous projection was retained.");

            return false;
        }
        $this->info("User [{$userId}]: Account characters synchronized.");

        return true;
    }
}
