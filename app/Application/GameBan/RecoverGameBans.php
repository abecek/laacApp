<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Domain\GameBan\Contracts\GameBanSourceInterface;
use App\Domain\GameBan\GameBanSourceFailureException;
use App\Models\GameBan\GameAccountBanControl;
use App\Models\GameBan\GameAccountBanOperation;
use Illuminate\Database\QueryException;
use PDOException;

final readonly class RecoverGameBans
{
    public function __construct(
        private GameBanConfiguration $configuration,
        private FinalizeGameBan $finalize,
        private MirrorExternalGameBans $externalBans,
    ) {}

    /**
     * Verify uncertain results without replaying writes to TFS. Source errors preserve the pending state.
     *
     * Call only while holding the account_bans dataset lock.
     *
     * @throws GameBanSourceFailureException If a source read cannot be confirmed; remaining states are preserved.
     * @throws PDOException|QueryException If local recovery cannot be committed.
     */
    public function reconcile(GameBanSourceInterface $source): void
    {
        $scope = $this->configuration->scope();
        $operations = GameAccountBanOperation::query()->where($scope)->where('state', 'pending')
            ->orderBy('id')->limit(100)->get();
        foreach ($operations as $operation) {
            if ($operation->bridge_operation_id !== null) {
                continue; // Only the command receipt proves our write; an identical external ban is not that proof.
            }
            $this->verify($source, $operation);
        }

        $this->externalBans->synchronize($source);

        $controls = GameAccountBanControl::query()->where($scope)->orderBy('id')->cursor();
        foreach ($controls as $control) {
            if (GameAccountBanOperation::query()->where($scope)
                ->where('external_account_id', $control->external_account_id)->where('state', 'pending')->exists()) {
                continue;
            }
            $identity = $source->readBanIdentity($control->external_account_id);
            if ($identity?->fingerprint() !== $control->identity_fingerprint) {
                continue;
            }
            $current = $source->readAccountBan($control->external_account_id);
            if ($current === null || ($current->fingerprint() === $control->source_fingerprint
                && ! $current->isActiveAt(now()->timestamp))) {
                $this->finalize->release($control);
            }
        }
    }

    /**
     * Verify one pending operation; diverging source identity or state requires a human decision.
     *
     * @throws GameBanSourceFailureException If authoritative verification fails.
     * @throws PDOException|QueryException If local finalization fails.
     */
    private function verify(GameBanSourceInterface $source, GameAccountBanOperation $operation): void
    {
        $identity = $source->readBanIdentity($operation->external_account_id);
        if ($identity?->fingerprint() !== $operation->identity_fingerprint) {
            $operation->update(['state' => 'review']);

            return;
        }
        $current = $source->readAccountBan($operation->external_account_id);
        if ($current?->fingerprint() !== $operation->after_fingerprint) {
            $operation->update(['state' => 'review']);

            return;
        }
        $this->finalize->finish($operation, $current);
    }
}
