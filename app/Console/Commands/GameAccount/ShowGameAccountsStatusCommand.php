<?php

declare(strict_types=1);

namespace App\Console\Commands\GameAccount;

use App\Application\GameAccount\GameAccountConfiguration;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\UserGameAccountLink;
use Illuminate\Console\Command;

final class ShowGameAccountsStatusCommand extends Command
{
    protected $signature = 'game:accounts:status';

    protected $description = 'Show sanitized local game-account integration and reconciliation status.';

    public function handle(GameAccountConfiguration $configuration): int
    {
        $serverKey = (string) config('game-driver.server_key');
        $counts = UserGameAccountLink::query()
            ->where('server_key', $serverKey)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $latest = GameAccountOperation::query()
            ->where('server_key', $serverKey)
            ->latest('started_at')
            ->first();

        $this->table(['Property', 'Value'], [
            ['Integration', $configuration->enabled() ? 'enabled' : 'disabled'],
            ['Server key', $serverKey],
            ['Active links', (string) ($counts[GameAccountLinkStatus::Active->value] ?? 0)],
            ['Pending links', (string) ($counts[GameAccountLinkStatus::Pending->value] ?? 0)],
            [
                'Pending email verification',
                (string) ($counts[GameAccountLinkStatus::PendingEmailVerification->value] ?? 0),
            ],
            [
                'Reconciliation required',
                (string) ($counts[GameAccountLinkStatus::ReconciliationRequired->value] ?? 0),
            ],
            ['Latest operation', $latest?->status->value ?? 'never'],
            ['Latest duration', $latest?->duration_ms === null ? 'n/a' : $latest->duration_ms.' ms'],
        ]);

        return self::SUCCESS;
    }
}
