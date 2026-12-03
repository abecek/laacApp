<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Data\GameAccountReconciliationResult;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\GameAccount\Contracts\GameAccountLookupInterface;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameDriver\GameDriverCapability;
use App\Models\GameAccount\UserGameAccountLink;

/**
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
 * @SuppressWarnings("PHPMD.CyclomaticComplexity")
 * @SuppressWarnings("PHPMD.NPathComplexity")
 * @SuppressWarnings("PHPMD.ExcessiveMethodLength")
 */
final readonly class ReconcileGameAccountLinks
{
    public function __construct(
        private GameAccountConfiguration $configuration,
        private ResolveActiveGameDriver $driverResolver,
    ) {}

    /** Check only linked LAAC identities; importing unrelated engine accounts belongs to milestone 10.1. */
    public function reconcile(bool $dryRun = false): GameAccountReconciliationResult
    {
        $startedAt = hrtime(true);

        if (! $this->configuration->enabled()) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::DriverDisabled,
                'Game-account integration is disabled.',
            );
        }

        try {
            $driver = $this->driverResolver->resolve();
        } catch (GameDriverOperationException $exception) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'Game-account reconciliation cannot resolve the configured driver.',
                $exception,
            );
        }

        if (! $driver->descriptor()->supports(GameDriverCapability::AccountLookup)
            || ! $driver instanceof GameAccountLookupInterface
        ) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::CapabilityNotSupported,
                'The configured game driver cannot look up linked accounts.',
            );
        }

        $checked = $reconciled = $requiresAttention = $missing = 0;
        $links = UserGameAccountLink::query()
            ->with('user:id,nickname,email')
            ->where('server_key', (string) config('game-driver.server_key'))
            ->whereIn('status', [
                GameAccountLinkStatus::Pending->value,
                GameAccountLinkStatus::Active->value,
                GameAccountLinkStatus::ReconciliationRequired->value,
            ])
            ->orderByRaw('CASE WHEN last_reconciled_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('last_reconciled_at')
            ->orderBy('id')
            ->limit($this->configuration->reconciliationBatchSize())
            ->get();

        foreach ($links as $link) {
            $checked++;

            if ($link->driver_key !== $driver->descriptor()->key
                || $link->driver_profile !== $driver->descriptor()->profile
            ) {
                $requiresAttention++;
                $this->markRequiresAttention($link, $dryRun);

                continue;
            }

            $record = $link->external_account_id === null
                ? $driver->findGameAccountByNickname((string) $link->user?->nickname)
                : $driver->findGameAccountByExternalId($link->external_account_id);

            if ($record === null) {
                $missing++;
                $requiresAttention++;

                $this->markRequiresAttention($link, $dryRun);

                continue;
            }

            $identityMatches = hash_equals(strtolower((string) $link->user?->nickname), strtolower($record->nickname))
                && hash_equals(strtolower((string) $link->user?->email), strtolower($record->email));

            if (! $identityMatches) {
                $requiresAttention++;

                $this->markRequiresAttention($link, $dryRun);

                continue;
            }

            if (UserGameAccountLink::query()
                ->where('server_key', $link->server_key)
                ->where('external_account_id', $record->externalAccountId)
                ->whereKeyNot($link->getKey())
                ->exists()
            ) {
                $requiresAttention++;
                $this->markRequiresAttention($link, $dryRun);

                continue;
            }

            $reconciled++;

            if (! $dryRun) {
                // An in-flight lookup can predate a premium receipt that updated this link.
                UserGameAccountLink::query()->whereKey($link->id)
                    ->where('premium_ends_at', $link->premium_ends_at)
                    ->update([
                        'external_account_id' => $record->externalAccountId,
                        'status' => GameAccountLinkStatus::Active,
                        'premium_ends_at' => $record->premiumEndsAt,
                        'last_reconciled_at' => now(),
                    ]);
            }
        }

        return new GameAccountReconciliationResult(
            $checked,
            $reconciled,
            $requiresAttention,
            $missing,
            $dryRun,
            max(0, (int) floor((hrtime(true) - $startedAt) / 1_000_000)),
        );
    }

    /** Move attempted links to the back of the bounded queue so one bad row cannot starve every later link. */
    private function markRequiresAttention(UserGameAccountLink $link, bool $dryRun): void
    {
        if ($dryRun) {
            return;
        }

        $link->forceFill([
            'status' => GameAccountLinkStatus::ReconciliationRequired,
            'premium_ends_at' => null,
            'last_reconciled_at' => now(),
        ])->save();
    }
}
