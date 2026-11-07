<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameAccount\Contracts\GameAccountBulkReaderInterface;
use App\Domain\GameAccount\Contracts\GameAccountEmailUpdaterInterface;
use App\Domain\GameAccount\Contracts\GameAccountLookupInterface;
use App\Domain\GameAccount\Contracts\GameAccountPasswordUpdaterInterface;
use App\Domain\GameAccount\Contracts\GameAccountProvisionerInterface;
use App\Domain\GameAccount\Contracts\PendingGameLoginBlockInterface;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverFailureCategory;

/** Validate exact agreement between account capabilities and their core-owned interfaces. */
final class GameAccountDriverContractValidator
{
    public function validate(GameDriverInterface $driver): void
    {
        $this->capabilityMatchesInterface(
            $driver,
            GameDriverCapability::AccountLookup,
            GameAccountLookupInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver,
            GameDriverCapability::AccountBulkRead,
            GameAccountBulkReaderInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver,
            GameDriverCapability::AccountCreate,
            GameAccountProvisionerInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver,
            GameDriverCapability::AccountPendingEmailVerificationLoginBlock,
            PendingGameLoginBlockInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver,
            GameDriverCapability::AccountEmailChange,
            GameAccountEmailUpdaterInterface::class,
        );
        $this->capabilityMatchesInterface(
            $driver,
            GameDriverCapability::AccountPasswordChange,
            GameAccountPasswordUpdaterInterface::class,
        );
    }

    /** @param class-string $interface */
    private function capabilityMatchesInterface(
        GameDriverInterface $driver,
        GameDriverCapability $capability,
        string $interface,
    ): void {
        if ($driver->descriptor()->supports($capability) !== is_a($driver, $interface)) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::DriverApiIncompatible,
                'The configured game driver does not satisfy the LAAC driver contract.',
            );
        }
    }
}
