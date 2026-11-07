<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Domain\GameBan\GameBanAction;
use App\Models\GameBan\GameAccountBanControl;
use App\Models\GameBan\GameAccountBanOperation;
use Illuminate\Database\QueryException;

final class FindGameBanImposition
{
    /**
     * Recover legacy provenance through the exact committed fingerprint chain, never by matching nicknames.
     *
     * @throws QueryException If the local operation journal cannot be read.
     */
    public function find(GameAccountBanControl $control): ?GameAccountBanOperation
    {
        if ($control->origin !== 'laac') {
            return null;
        }
        $operations = GameAccountBanOperation::query()->where([
            'server_key' => $control->getAttribute('server_key'),
            'driver_key' => $control->getAttribute('driver_key'),
            'driver_profile' => $control->getAttribute('driver_profile'),
            'user_id' => $control->user_id, 'link_id' => $control->link_id,
            'external_account_id' => $control->external_account_id,
            'identity_fingerprint' => $control->identity_fingerprint, 'state' => 'completed',
        ])->whereIn('action', [GameBanAction::Impose, GameBanAction::Shorten])->get()
            ->groupBy('after_fingerprint');
        $fingerprint = $control->source_fingerprint;
        $visited = [];
        while (! isset($visited[$fingerprint])) {
            $visited[$fingerprint] = true;
            $candidates = $operations->get($fingerprint);
            if ($candidates === null || $candidates->count() !== 1) {
                return null;
            }
            $operation = $candidates->first();
            if ($operation->action === GameBanAction::Impose) {
                return $operation->before_fingerprint === null ? $operation : null;
            }
            if ($operation->before_fingerprint === null) {
                return null;
            }
            $fingerprint = $operation->before_fingerprint;
        }

        return null;
    }
}
