<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\GameAccount\Data\GameAccountLinkDeliveryResult;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\Notifications\GameAccountReconstructionLinkNotification;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\GameAccount\GameAccountReconstruction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Mail one bounded batch of reconstruction links.
 *
 * Delivery is deliberately separate from import so an operator reviews parked records before any player
 * is contacted. Only classified, contactable records are ever selected.
 *
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class SendGameAccountReconstructionLinks
{
    public function __construct(
        private GameAccountConfiguration $configuration,
        private GameAccountReconstructionConfiguration $reconstructionConfig,
        private IssueGameAccountReconstructionLink $links,
        private GameAccountOperationsLogger $logger,
    ) {}

    /**
     * Sweep lapsed links, then issue and mail a bounded batch.
     *
     * @throws GameAccountOperationException when integration is disabled
     * @throws Throwable when issuing a link fails
     */
    public function send(bool $dryRun = false): GameAccountLinkDeliveryResult
    {
        $startedAt = hrtime(true);

        if (! $this->configuration->enabled()) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::DriverDisabled,
                'Game-account integration is disabled.',
            );
        }

        $serverKey = (string) config('game-driver.server_key');
        $expirable = $this->expirableQuery($serverKey);
        $expiredSwept = $dryRun
            ? $expirable->count()
            : $expirable->update(['status' => GameAccountReconstructionStatus::Expired->value]);

        $candidates = $this->selectCandidates($serverKey);
        $sent = $failed = 0;

        if (! $dryRun) {
            foreach ($candidates as $record) {
                $this->deliver($record) ? $sent++ : $failed++;
            }
        }

        $result = new GameAccountLinkDeliveryResult(
            expiredSwept: $expiredSwept,
            selected: $candidates->count(),
            sent: $sent,
            failed: $failed,
            dryRun: $dryRun,
            durationMs: max(0, (int) floor((hrtime(true) - $startedAt) / 1_000_000)),
        );

        $this->safelyLog(fn () => $this->logger->reconstructionLinksSent(
            $serverKey,
            $result->selected,
            $result->sent,
            $result->failed,
            $result->expiredSwept,
            $result->durationMs,
        ));

        return $result;
    }

    /**
     * Find delivered records whose every link has lapsed.
     *
     * A record only returns to the queue once no usable link remains, so a live link is never duplicated.
     *
     * @return Builder<GameAccountReconstruction>
     */
    private function expirableQuery(string $serverKey): Builder
    {
        return GameAccountReconstruction::query()
            ->where('server_key', $serverKey)
            ->where('status', GameAccountReconstructionStatus::LinkSent->value)
            ->whereDoesntHave('tokens', static fn (Builder $tokens): Builder => $tokens
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now()));
    }

    /**
     * Select a bounded batch, oldest first, capped by the configured attempt limit.
     *
     * Records that have never been contacted come first, so a repeatedly failing address cannot starve
     * players who have not been mailed at all.
     *
     * @return Collection<int, GameAccountReconstruction>
     */
    private function selectCandidates(string $serverKey): Collection
    {
        return GameAccountReconstruction::query()
            ->where('server_key', $serverKey)
            ->whereIn('status', [
                GameAccountReconstructionStatus::Ready->value,
                GameAccountReconstructionStatus::Expired->value,
            ])
            ->whereNotNull('email_normalized')
            ->where('link_send_count', '<', $this->reconstructionConfig->maxSendAttempts())
            ->orderByRaw('CASE WHEN link_sent_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('link_sent_at')
            ->orderBy('id')
            ->limit($this->reconstructionConfig->sendBatchSize())
            ->get();
    }

    /**
     * Issue a link, record the attempt, then mail it.
     *
     * The attempt is recorded before delivery is attempted, so an address that always fails is retried a
     * bounded number of times instead of blocking the batch forever. Mail is sent outside the issuing
     * transaction: holding a database transaction open across SMTP is unacceptable.
     *
     * @throws Throwable when issuing the link fails
     */
    private function deliver(GameAccountReconstruction $record): bool
    {
        $created = $this->links->issue($record, [
            GameAccountReconstructionStatus::Ready,
            GameAccountReconstructionStatus::Expired,
        ]);

        try {
            Notification::route('mail', (string) $record->email)->notify(
                new GameAccountReconstructionLinkNotification(
                    $record->account_name,
                    $created->rawToken,
                    $created->expiresAt,
                ),
            );

            return true;
        } catch (Throwable $exception) {
            // The link stays live so the next sweep can retry it; only the delivery failed.
            report($exception);

            return false;
        }
    }

    private function safelyLog(callable $write): void
    {
        try {
            $write();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
